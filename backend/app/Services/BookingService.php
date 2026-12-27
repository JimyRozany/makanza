<?php

namespace App\Services;

use App\Enums\BookingStatus;
use App\Enums\ListingAudience;
use App\Enums\ListingPurpose;
use App\Enums\RecordStatus;
use App\Enums\RentalMode;
use App\Enums\RentalStatus;
use App\Enums\StudentVerificationStatus;
use App\Exceptions\ApiException;
use App\Models\Bed;
use App\Models\Booking;
use App\Models\PropertyUnit;
use App\Models\Rental;
use App\Models\RentalListing;
use App\Models\Room;
use App\Models\User;
use App\Support\SettingsRegistry;
use Carbon\CarbonImmutable;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class BookingService
{
    public function __construct(
        private StatusHistoryRecorder $historyRecorder,
        private AuditLogger $auditLogger,
        private RentableAvailability $availability,
        private ListingWorkflowService $listingWorkflow,
        private RentPaymentScheduleService $schedule,
        private CommissionService $commissions,
        private ReferralService $referrals,
        private Notifier $notifier,
        private SettingsRegistry $settings,
    ) {}

    /** @param array<string, mixed> $data */
    public function create(User $student, array $data): Booking
    {
        try {
            return DB::transaction(function () use ($student, $data): Booking {
                $listing = RentalListing::query()->lockForUpdate()->findOrFail($data['listing_id']);

                if ($listing->purpose === ListingPurpose::Sale) {
                    throw new ApiException('listing_not_rentable', 'A sale listing cannot be booked. Request a viewing or contact the owner.', 422);
                }
                if ($listing->status->value !== 'published') {
                    throw new ApiException('listing_unavailable', 'The listing is not available for booking.', 422);
                }
                if ((int) $listing->created_by === $student->id) {
                    throw new ApiException('listing_unavailable', 'You cannot book your own listing.', 422);
                }
                [$rentableType, $rentableId] = $this->resolvePlace($listing, isset($data['place_id']) ? (int) $data['place_id'] : null);
                if (! $this->availability->isAvailable($rentableType, $rentableId)) {
                    throw new ApiException('listing_unavailable', 'The place is reserved or occupied.', 422);
                }

                $this->assertStudentEligible($student, $listing);

                $moveIn = $data['desired_move_in'] ?? null;
                if ($moveIn !== null) {
                    if ($listing->available_from && $moveIn < $listing->available_from->toDateString()) {
                        throw new ApiException('listing_unavailable', 'The listing is not available on the requested date.', 422);
                    }
                    if ($listing->available_until && $moveIn > $listing->available_until->toDateString()) {
                        throw new ApiException('listing_unavailable', 'The listing is not available on the requested date.', 422);
                    }
                }

                $booking = new Booking([
                    'message' => $data['message'] ?? null,
                    'desired_move_in' => $moveIn,
                    'occupants' => $data['occupants'] ?? null,
                    'stay_length_periods' => $data['stay_length_periods'] ?? null,
                ]);
                $booking->rental_listing_id = $listing->id;
                $booking->tenant_id = $student->id;
                $booking->rentable_type = $rentableType;
                $booking->rentable_id = $rentableId;
                $booking->status = BookingStatus::Pending;
                $booking->expires_at = now()->addDays((int) $this->settings->value('booking.expiry_days'));
                $booking->save();

                $this->historyRecorder->record($booking, null, BookingStatus::Pending->value, $student->id, null, 'booking');
                $this->notifier->send(
                    $listing->unit->property->landlord,
                    'booking.created',
                    'New booking request',
                    'A student requested to book a home.',
                    ['booking_id' => $booking->id, 'listing_id' => $listing->id],
                );

                return $booking->refresh();
            });
        } catch (UniqueConstraintViolationException) {
            throw new ApiException('duplicate_active_booking', 'You already have an active booking for this listing.', 409);
        }
    }

    public function accept(Booking $booking, User $actor, ?string $note = null): Booking
    {
        return $this->transition($booking, $actor, [BookingStatus::Pending], BookingStatus::Accepted, [
            'responded_by' => $actor->id,
            'responded_at' => now(),
            'response_note' => $note,
        ], 'booking.accepted');
    }

    public function reject(Booking $booking, User $actor, ?string $note = null): Booking
    {
        return $this->transition($booking, $actor, [BookingStatus::Pending], BookingStatus::Rejected, [
            'responded_by' => $actor->id,
            'responded_at' => now(),
            'response_note' => $note,
        ], 'booking.rejected');
    }

    public function cancel(Booking $booking, ?User $actor, string $reasonCode, ?string $note = null, bool $system = false): Booking
    {
        return DB::transaction(function () use ($booking, $actor, $reasonCode, $note, $system): Booking {
            $locked = Booking::query()->lockForUpdate()->findOrFail($booking->id);
            if (! $locked->status->isActive()) {
                throw new ApiException('invalid_transition', 'The booking status transition is not allowed.', 422);
            }

            $from = $locked->status;
            $locked->forceFill([
                'status' => BookingStatus::Cancelled,
                'cancelled_by' => $actor?->id,
                'cancelled_at' => now(),
                'cancel_reason_code' => $reasonCode,
                'cancel_note' => $note,
            ])->save();

            $this->historyRecorder->record($locked, $from->value, BookingStatus::Cancelled->value, $actor?->id, $note, 'booking', $system);
            $this->auditLogger->record('booking.cancelled', $locked, ['status' => $from->value], ['status' => 'cancelled', 'reason_code' => $reasonCode], $actor);
            $this->cancelOpenAppointments($locked, $actor, $note);

            $this->notifier->send($locked->tenant, 'booking.cancelled', 'Booking cancelled', 'A booking request was cancelled.', ['booking_id' => $locked->id]);

            return $locked->refresh();
        });
    }

    /** @param array<string, mixed> $data */
    public function complete(Booking $booking, User $actor, array $data): Rental
    {
        try {
            return DB::transaction(function () use ($booking, $actor, $data): Rental {
                $initial = Booking::query()->findOrFail($booking->id);
                $listingInitial = RentalListing::query()->findOrFail($initial->rental_listing_id);
                $unitInitial = PropertyUnit::query()->findOrFail($listingInitial->unit_id);

                $property = $listingInitial->unit->property()->lockForUpdate()->findOrFail($listingInitial->unit->property_id);
                $unit = PropertyUnit::query()->lockForUpdate()->findOrFail($unitInitial->id);
                $rentable = $this->lockRentable($initial->rentable_type, $initial->rentable_id, $unit->id);
                $listing = RentalListing::query()->lockForUpdate()->findOrFail($listingInitial->id);
                $locked = Booking::query()->lockForUpdate()->findOrFail($initial->id);

                if ($locked->status !== BookingStatus::Accepted) {
                    throw new ApiException('invalid_transition', 'Only an accepted booking can be completed.', 422);
                }
                if (! $this->availability->isAvailable($locked->rentable_type, $locked->rentable_id)) {
                    throw new ApiException('rentable_occupied', 'The rentable is already reserved or occupied.', 409);
                }
                if ($listing->status->value !== 'published') {
                    throw new ApiException('listing_unavailable', 'The listing is not published.', 422);
                }

                $startDate = CarbonImmutable::parse($data['start_date'])->startOfDay();
                $endDate = CarbonImmutable::parse($data['end_date'])->startOfDay();
                if ($endDate->lessThan($startDate)) {
                    throw new ApiException('invalid_dates', 'The end date must be on or after the start date.', 422);
                }
                $this->assertDurationAllowed($listing, $startDate, $endDate);
                $occupants = (int) ($data['occupants_count'] ?? $locked->occupants ?? 1);
                $this->assertCapacity($locked->rentable_type, $rentable, $occupants);

                $status = $startDate->lessThanOrEqualTo(CarbonImmutable::today()) ? RentalStatus::Active : RentalStatus::Upcoming;
                $rental = new Rental(['occupants_count' => $occupants]);
                $rental->forceFill([
                    'booking_id' => $locked->id,
                    'rental_listing_id' => $listing->id,
                    'unit_id' => $unit->id,
                    'property_id' => $property->id,
                    'rentable_type' => $locked->rentable_type,
                    'rentable_id' => $locked->rentable_id,
                    'student_id' => $locked->tenant_id,
                    'owner_id' => $property->landlord_id,
                    'start_date' => $startDate->toDateString(),
                    'end_date' => $endDate->toDateString(),
                    'price_amount' => $this->placePrice($locked->rentable_type, $rentable) ?? $listing->price_amount,
                    'currency_code' => $listing->currency_code,
                    'rental_period' => 'monthly',
                    'deposit_amount' => $listing->deposit_amount,
                    'status' => $status,
                    'activated_at' => $status === RentalStatus::Active ? now() : null,
                ])->save();

                $from = $locked->status;
                $locked->forceFill([
                    'status' => BookingStatus::Completed,
                    'completed_by' => $actor->id,
                    'completed_at' => now(),
                ])->save();
                $this->historyRecorder->record($locked, $from->value, BookingStatus::Completed->value, $actor->id, null, 'booking');
                $this->historyRecorder->record($rental, null, $status->value, $actor->id, 'Created from an accepted booking.', 'rental');

                $this->cancelCompetingBookings($locked, $actor);
                $this->listingWorkflow->afterRentalCreated($listing, $actor);
                $this->schedule->generateForRental($rental);
                $this->commissions->generateForRental($rental);
                $this->referrals->onRentalEvent($rental, 'rental_created');
                if ($status === RentalStatus::Active) {
                    $this->referrals->onRentalEvent($rental, 'rental_started');
                }
                $this->auditLogger->record('booking.completed', $locked, ['status' => 'accepted'], ['status' => 'completed', 'rental_id' => $rental->id], $actor);

                $this->notifier->send($locked->tenant, 'rental.created', 'Booking completed', 'Your booking was completed and a rental was created.', ['rental_id' => $rental->id]);
                $this->notifier->send($property->landlord, 'rental.created', 'Rental created', 'A booking was completed for your home.', ['rental_id' => $rental->id]);

                return $rental->refresh();
            });
        } catch (UniqueConstraintViolationException) {
            throw new ApiException('rentable_occupied', 'Another booking was completed for this rentable first.', 409);
        }
    }

    public function expirePastDue(): int
    {
        $count = 0;
        Booking::query()
            ->whereIn('status', [BookingStatus::Pending, BookingStatus::Accepted])
            ->whereNotNull('expires_at')
            ->where('expires_at', '<', now())
            ->orderBy('id')
            ->chunkById(100, function ($bookings) use (&$count): void {
                foreach ($bookings as $booking) {
                    $this->cancel($booking, null, 'expired', 'The booking request expired.', true);
                    $count++;
                }
            });

        return $count;
    }

    /** D110 (1): the student-profile rules apply to student-audience listings only. */
    private function assertStudentEligible(User $student, RentalListing $listing): void
    {
        $forStudents = $listing->audience === ListingAudience::Student;
        if ($forStudents && (bool) $this->settings->value('booking.require_student_profile')) {
            $profile = $student->studentProfile()->first();
            $requiredFields = $this->settings->value('student_profile.required_fields');
            if ($profile === null || ! $profile->isComplete(is_array($requiredFields) ? $requiredFields : null)) {
                throw new ApiException('student_profile_required', 'A complete student profile is required before booking.', 422);
            }
        }

        if ($forStudents && (bool) $this->settings->value('booking.require_verified_student')) {
            $profile = $student->studentProfile()->first();
            if ($profile?->verification_status !== StudentVerificationStatus::Verified) {
                throw new ApiException('student_not_verified', 'A verified student profile is required before booking.', 422);
            }
        }

        $max = $this->settings->value('booking.max_active_per_student');
        if (is_int($max) && $max > 0 && $student->bookings()->whereIn('status', BookingStatus::active())->count() >= $max) {
            throw new ApiException('too_many_active_bookings', 'The maximum number of active bookings was reached.', 422);
        }
    }

    /** Rent is monthly only (Stage R D101): durations are counted in months. */
    private function assertDurationAllowed(RentalListing $listing, CarbonImmutable $start, CarbonImmutable $end): void
    {
        $months = (int) $start->diffInMonths($end) + 1;
        $min = $this->settings->value('rental.min_duration');
        $max = $this->settings->value('rental.max_duration');
        if (is_int($min) && $months < $min) {
            throw new ApiException('invalid_duration', 'The rental duration is shorter than allowed.', 422);
        }
        if (is_int($max) && $months > $max) {
            throw new ApiException('invalid_duration', 'The rental duration is longer than allowed.', 422);
        }
    }

    /**
     * The place a booking takes: the unit for a whole-unit listing, or the chosen active, priced room/bed of the
     * listing's unit for a per-room/per-bed listing (D93).
     *
     * @return array{0: string, 1: int}
     */
    private function resolvePlace(RentalListing $listing, ?int $placeId): array
    {
        $unit = $listing->unit;
        $mode = $listing->rentalMode();
        if ($mode === RentalMode::WholeUnit) {
            if ($placeId !== null) {
                throw ValidationException::withMessages(['place_id' => ['This listing rents the whole property.']]);
            }

            return ['unit', $unit->id];
        }
        if ($placeId === null) {
            throw ValidationException::withMessages(['place_id' => ['Choose a room or bed.']]);
        }
        $exists = $mode === RentalMode::PerRoom
            ? Room::query()->whereKey($placeId)->where('unit_id', $unit->id)->where('status', RecordStatus::Active)->whereNotNull('price_amount')->exists()
            : Bed::query()->whereKey($placeId)->where('status', RecordStatus::Active)->whereNotNull('price_amount')
                ->whereHas('room', fn ($room) => $room->where('unit_id', $unit->id)->where('status', RecordStatus::Active))->exists();
        if (! $exists) {
            throw ValidationException::withMessages(['place_id' => ['The selected place is not part of this listing.']]);
        }

        return [$mode === RentalMode::PerRoom ? 'room' : 'bed', $placeId];
    }

    private function placePrice(string $type, PropertyUnit|Room|Bed $rentable): ?string
    {
        return in_array($type, ['room', 'bed'], true) && ($rentable instanceof Room || $rentable instanceof Bed) && $rentable->price_amount !== null
            ? (string) $rentable->price_amount
            : null;
    }

    private function assertCapacity(string $type, PropertyUnit|Room|Bed $rentable, int $occupants): void
    {
        $capacity = match ($type) {
            'unit' => $rentable instanceof PropertyUnit ? $rentable->max_occupants : null,
            'room' => $rentable instanceof Room ? $rentable->capacity : null,
            'bed' => 1,
            default => null,
        };

        if ($occupants < 1 || ($capacity !== null && $occupants > $capacity)) {
            throw new ApiException('invalid_occupants', 'The number of occupants exceeds the rentable capacity.', 422);
        }
    }

    private function lockRentable(string $type, int $id, int $unitId): PropertyUnit|Room|Bed
    {
        return match ($type) {
            'unit' => PropertyUnit::query()->lockForUpdate()->findOrFail($unitId),
            'room' => Room::query()->where('unit_id', $unitId)->lockForUpdate()->findOrFail($id),
            'bed' => Bed::query()->whereHas('room', fn ($query) => $query->where('unit_id', $unitId))->lockForUpdate()->findOrFail($id),
            default => throw new ApiException('rental_mode_conflict', 'The rentable type is not supported.', 422),
        };
    }

    private function cancelCompetingBookings(Booking $winner, User $actor): void
    {
        $competitors = Booking::query()
            ->where('rentable_type', $winner->rentable_type)
            ->where('rentable_id', $winner->rentable_id)
            ->whereKeyNot($winner->id)
            ->whereIn('status', BookingStatus::active())
            ->lockForUpdate()
            ->get();

        foreach ($competitors as $competitor) {
            $from = $competitor->status;
            $competitor->forceFill([
                'status' => BookingStatus::Cancelled,
                'cancelled_by' => null,
                'cancelled_at' => now(),
                'cancel_reason_code' => 'rentable_taken',
                'cancel_note' => 'Another booking was completed for this rentable.',
            ])->save();
            $this->historyRecorder->record($competitor, $from->value, BookingStatus::Cancelled->value, null, 'Another booking was completed.', 'booking', true);
            $this->cancelOpenAppointments($competitor, null, 'The rentable was taken.');
            $this->notifier->send($competitor->tenant, 'booking.cancelled', 'Booking cancelled', 'The home was rented to another student.', ['booking_id' => $competitor->id]);
        }
    }

    private function cancelOpenAppointments(Booking $booking, ?User $actor, ?string $note): void
    {
        $appointments = $booking->appointments()->whereIn('status', ['proposed', 'confirmed'])->get();
        foreach ($appointments as $appointment) {
            $from = $appointment->status->value;
            $appointment->forceFill([
                'status' => 'cancelled',
                'cancelled_by' => $actor?->id,
                'cancelled_at' => now(),
                'cancellation_reason' => $note ?? 'The booking was cancelled.',
            ])->save();
            $this->historyRecorder->record($appointment, $from, 'cancelled', $actor?->id, $note, 'appointment');
        }
    }

    /** @param list<BookingStatus> $allowedFrom
     * @param  array<string, mixed>  $changes
     */
    private function transition(Booking $booking, User $actor, array $allowedFrom, BookingStatus $to, array $changes, string $action): Booking
    {
        return DB::transaction(function () use ($booking, $actor, $allowedFrom, $to, $changes, $action): Booking {
            $locked = Booking::query()->lockForUpdate()->findOrFail($booking->id);
            if (! in_array($locked->status, $allowedFrom, true)) {
                throw new ApiException('invalid_transition', 'The booking status transition is not allowed.', 422);
            }

            $from = $locked->status;
            $locked->forceFill(['status' => $to] + $changes)->save();
            $this->historyRecorder->record($locked, $from->value, $to->value, $actor->id, $changes['response_note'] ?? null, 'booking');
            $this->auditLogger->record($action, $locked, ['status' => $from->value], ['status' => $to->value], $actor);

            $this->notifier->send(
                $to === BookingStatus::Accepted ? $locked->tenant : $locked->tenant,
                'booking.'.$to->value,
                $to === BookingStatus::Accepted ? 'Booking accepted' : 'Booking rejected',
                $to === BookingStatus::Accepted ? 'The owner accepted your booking request.' : 'The owner rejected your booking request.',
                ['booking_id' => $locked->id],
            );

            return $locked->refresh();
        });
    }
}
