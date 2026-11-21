<?php

namespace App\Services;

use App\Enums\AppointmentStatus;
use App\Enums\BookingStatus;
use App\Exceptions\ApiException;
use App\Models\Booking;
use App\Models\RentalListing;
use App\Models\User;
use App\Models\ViewingAppointment;
use App\Support\SettingsRegistry;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

class AppointmentService
{
    public function __construct(
        private StatusHistoryRecorder $historyRecorder,
        private Notifier $notifier,
        private SettingsRegistry $settings,
    ) {}

    /** @param array<string, mixed> $data */
    public function propose(User $actor, array $data): ViewingAppointment
    {
        return DB::transaction(function () use ($actor, $data): ViewingAppointment {
            $listing = RentalListing::query()->lockForUpdate()->findOrFail($data['listing_id']);
            $ownerId = (int) $listing->unit->property->landlord_id;
            $isOwner = $actor->id === $ownerId;

            if ($isOwner) {
                $tenant = $this->resolveTenantForOwner($actor, $listing, $data);
            } else {
                if ($listing->status->value !== 'published') {
                    throw new ApiException('listing_unavailable', 'The listing is not available for a viewing.', 422);
                }
                if ((int) $listing->created_by === $actor->id) {
                    throw new ApiException('listing_unavailable', 'You cannot book a viewing on your own listing.', 422);
                }
                $tenant = $this->resolveTenantForStudent($actor, $listing, $data);
            }

            $startsAt = CarbonImmutable::parse($data['starts_at'])->utc();
            $endsAt = CarbonImmutable::parse($data['ends_at'])->utc();
            if ($endsAt->lessThanOrEqualTo($startsAt)) {
                throw new ApiException('invalid_appointment', 'The appointment end must be after its start.', 422);
            }
            if ($startsAt->lessThanOrEqualTo(CarbonImmutable::now())) {
                throw new ApiException('invalid_appointment', 'The appointment must be in the future.', 422);
            }

            $this->assertNoOverlap($listing, $startsAt, $endsAt);

            $appointment = (new ViewingAppointment)->forceFill([
                'rental_listing_id' => $listing->id,
                'booking_id' => isset($data['booking_id']) ? (int) $data['booking_id'] : null,
                'tenant_id' => $tenant->id,
                'proposed_by' => $actor->id,
                'status' => AppointmentStatus::Proposed,
                'starts_at' => $startsAt,
                'ends_at' => $endsAt,
                'timezone' => $data['timezone'] ?? ($this->settings->value('general.timezone') ?: config('app.timezone')),
                'note' => $data['note'] ?? null,
            ]);
            $appointment->save();

            $this->historyRecorder->record($appointment, null, AppointmentStatus::Proposed->value, $actor->id, null, 'appointment');
            $this->notifier->send(
                $isOwner ? $tenant : User::query()->find($ownerId),
                'appointment.proposed',
                'New viewing appointment',
                'A viewing appointment was proposed.',
                ['appointment_id' => $appointment->id],
            );

            return $appointment->refresh();
        });
    }

    public function confirm(ViewingAppointment $appointment, User $actor): ViewingAppointment
    {
        return DB::transaction(function () use ($appointment, $actor): ViewingAppointment {
            $locked = ViewingAppointment::query()->lockForUpdate()->findOrFail($appointment->id);
            $this->authorizeParty($locked, $actor);

            if ($locked->status !== AppointmentStatus::Proposed) {
                throw new ApiException('invalid_transition', 'Only a proposed appointment can be confirmed.', 422);
            }
            if ((int) $locked->proposed_by === $actor->id) {
                throw new ApiException('invalid_transition', 'The other party must confirm the appointment.', 422);
            }

            $locked->forceFill([
                'status' => AppointmentStatus::Confirmed,
                'confirmed_at' => now(),
            ])->save();
            $this->historyRecorder->record($locked, AppointmentStatus::Proposed->value, AppointmentStatus::Confirmed->value, $actor->id, null, 'appointment');
            $this->notifier->send(
                User::query()->find($locked->proposed_by),
                'appointment.confirmed',
                'Viewing confirmed',
                'The viewing appointment was confirmed.',
                ['appointment_id' => $locked->id],
            );

            return $locked->refresh();
        });
    }

    public function cancel(ViewingAppointment $appointment, User $actor, ?string $reason = null): ViewingAppointment
    {
        return DB::transaction(function () use ($appointment, $actor, $reason): ViewingAppointment {
            $locked = ViewingAppointment::query()->lockForUpdate()->findOrFail($appointment->id);
            $this->authorizeParty($locked, $actor);

            if (! $locked->status->isOpen()) {
                throw new ApiException('invalid_transition', 'This appointment cannot be cancelled.', 422);
            }

            $from = $locked->status;
            $locked->forceFill([
                'status' => AppointmentStatus::Cancelled,
                'cancelled_by' => $actor->id,
                'cancelled_at' => now(),
                'cancellation_reason' => $reason,
            ])->save();
            $this->historyRecorder->record($locked, $from->value, AppointmentStatus::Cancelled->value, $actor->id, $reason, 'appointment');

            $otherId = (int) $locked->proposed_by === $actor->id ? $locked->tenant_id : $locked->proposed_by;
            $this->notifier->send(
                User::query()->find($otherId),
                'appointment.cancelled',
                'Viewing cancelled',
                'A viewing appointment was cancelled.',
                ['appointment_id' => $locked->id],
            );

            return $locked->refresh();
        });
    }

    public function complete(ViewingAppointment $appointment, User $actor): ViewingAppointment
    {
        return $this->closeAs($appointment, $actor, AppointmentStatus::Completed);
    }

    public function markNoShow(ViewingAppointment $appointment, User $actor): ViewingAppointment
    {
        return $this->closeAs($appointment, $actor, AppointmentStatus::NoShow);
    }

    private function closeAs(ViewingAppointment $appointment, User $actor, AppointmentStatus $status): ViewingAppointment
    {
        return DB::transaction(function () use ($appointment, $actor, $status): ViewingAppointment {
            $locked = ViewingAppointment::query()->lockForUpdate()->findOrFail($appointment->id);
            $listing = $locked->listing;
            if ((int) $listing->unit->property->landlord_id !== $actor->id) {
                throw new ApiException('invalid_transition', 'Only the owner can close a viewing appointment.', 422);
            }
            if ($locked->status !== AppointmentStatus::Confirmed) {
                throw new ApiException('invalid_transition', 'Only a confirmed appointment can be closed.', 422);
            }
            if (CarbonImmutable::parse($locked->starts_at)->isFuture()) {
                throw new ApiException('invalid_transition', 'The appointment has not started yet.', 422);
            }

            $locked->forceFill([
                'status' => $status,
                'completed_at' => $status === AppointmentStatus::Completed ? now() : null,
            ])->save();
            $this->historyRecorder->record($locked, AppointmentStatus::Confirmed->value, $status->value, $actor->id, null, 'appointment');

            return $locked->refresh();
        });
    }

    /** @param array<string, mixed> $data */
    private function resolveTenantForOwner(User $owner, RentalListing $listing, array $data): User
    {
        if (isset($data['booking_id'])) {
            $booking = Booking::query()->lockForUpdate()->findOrFail($data['booking_id']);
            if ((int) $booking->rental_listing_id !== $listing->id || ! $booking->status->isActive()) {
                throw new ApiException('invalid_booking', 'The booking is not active for this listing.', 422);
            }

            return User::query()->findOrFail($booking->tenant_id);
        }

        if (! isset($data['tenant_id'])) {
            throw new ApiException('invalid_tenant', 'A tenant or booking is required.', 422);
        }

        $tenant = User::query()->findOrFail($data['tenant_id']);
        if ($tenant->id === $owner->id) {
            throw new ApiException('invalid_tenant', 'The owner cannot be the tenant of their own viewing.', 422);
        }

        return $tenant;
    }

    /** @param array<string, mixed> $data */
    private function resolveTenantForStudent(User $student, RentalListing $listing, array $data): User
    {
        if (! isset($data['booking_id'])) {
            return $student;
        }

        $booking = Booking::query()->lockForUpdate()->findOrFail($data['booking_id']);
        if ((int) $booking->tenant_id !== $student->id) {
            throw new ApiException('invalid_booking', 'The booking does not belong to you.', 422);
        }
        if ((int) $booking->rental_listing_id !== $listing->id) {
            throw new ApiException('invalid_booking', 'The booking does not belong to this listing.', 422);
        }
        if (! $booking->status->isActive()) {
            throw new ApiException('invalid_booking', 'The booking is not active.', 422);
        }

        return $student;
    }

    private function assertNoOverlap(RentalListing $listing, CarbonImmutable $startsAt, CarbonImmutable $endsAt): void
    {
        $exists = ViewingAppointment::query()
            ->where('rental_listing_id', $listing->id)
            ->whereIn('status', [AppointmentStatus::Proposed, AppointmentStatus::Confirmed])
            ->where('starts_at', '<', $endsAt)
            ->where('ends_at', '>', $startsAt)
            ->lockForUpdate()
            ->exists();

        if ($exists) {
            throw new ApiException('appointment_conflict', 'Another viewing is already scheduled for that time.', 409);
        }
    }

    private function authorizeParty(ViewingAppointment $appointment, User $actor): void
    {
        $ownerId = (int) $appointment->listing->unit->property->landlord_id;
        if ($actor->id !== (int) $appointment->tenant_id && $actor->id !== $ownerId) {
            throw new ApiException('not_found', 'The appointment was not found.', 404);
        }
    }
}
