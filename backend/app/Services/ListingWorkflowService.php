<?php

namespace App\Services;

use App\Enums\PropertyApprovalStatus;
use App\Enums\RecordStatus;
use App\Enums\RentalListingStatus;
use App\Enums\RentalMode;
use App\Exceptions\ApiException;
use App\Models\Bed;
use App\Models\Property;
use App\Models\PropertyUnit;
use App\Models\RentalListing;
use App\Models\Room;
use App\Models\Setting;
use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class ListingWorkflowService
{
    public function __construct(
        private StatusHistoryRecorder $historyRecorder,
        private AuditLogger $auditLogger,
        private Notifier $notifier,
    ) {}

    /** @param array<string, mixed> $data */
    public function createDraft(User $owner, array $data): RentalListing
    {
        try {
            return DB::transaction(function () use ($owner, $data): RentalListing {
                [$property, $unit, $rentable] = $this->lockRentableForOwner($data['rentable_type'], (int) $data['rentable_id'], $owner);
                $this->assertPropertyAndRentableWritable($property, $unit, $rentable);
                $this->assertModeMatches($data['rentable_type'], $unit);
                $this->assertCurrencyActive($data['currency_code']);
                $this->assertRentalPeriodAllowed($data['rental_period']);

                $listing = new RentalListing($data);
                $listing->unit_id = $unit->id;
                $listing->rentable_type = $data['rentable_type'];
                $listing->rentable_id = $rentable->id;
                $listing->created_by = $owner->id;
                $listing->status = RentalListingStatus::Draft;
                $listing->slug = $this->uniqueSlug($data['title'], $data['rentable_type'], $rentable->id);
                $listing->save();
                $this->auditLogger->recordCreated('listing.created', $listing, $owner);

                return $listing->refresh();
            });
        } catch (UniqueConstraintViolationException) {
            throw new ApiException('conflict', 'This rentable already has a non-terminal listing.', 409);
        }
    }

    /** @param array<string, mixed> $data */
    public function update(RentalListing $listing, User $owner, array $data): RentalListing
    {
        return DB::transaction(function () use ($listing, $owner, $data): RentalListing {
            $locked = RentalListing::query()->lockForUpdate()->findOrFail($listing->id);
            if ((int) $locked->created_by !== $owner->id) {
                throw (new ModelNotFoundException)->setModel(RentalListing::class, [$locked->id]);
            }
            if (! in_array($locked->status, [RentalListingStatus::Draft, RentalListingStatus::Rejected, RentalListingStatus::Published, RentalListingStatus::Paused], true)) {
                $this->invalidTransition();
            }

            $oldValues = $locked->attributesToArray();
            if (isset($data['currency_code'])) {
                $this->assertCurrencyActive($data['currency_code']);
            }
            $this->assertRentalPeriodAllowed($data['rental_period'] ?? $locked->rental_period);
            $availableFrom = $data['available_from'] ?? $locked->available_from?->toDateString();
            $availableUntil = array_key_exists('available_until', $data) ? $data['available_until'] : $locked->available_until?->toDateString();
            if ($availableFrom !== null && $availableUntil !== null && $availableUntil < $availableFrom) {
                throw ValidationException::withMessages(['available_until' => ['The available until date must be after or equal to the available from date.']]);
            }

            $from = $locked->status;
            $locked->fill($data);
            if ($from === RentalListingStatus::Rejected) {
                $locked->status = RentalListingStatus::Draft;
                $locked->rejection_reason = null;
            }
            $locked->save();

            if ($from === RentalListingStatus::Rejected) {
                $this->recordStatus($locked, $from, RentalListingStatus::Draft, $owner, 'Owner revised the rejected listing.');
            }
            $this->auditLogger->recordUpdated('listing.updated', $locked, $oldValues, $owner);

            return $locked->refresh();
        });
    }

    /**
     * A listing may be submitted together with its property while the property awaits review, so the owner
     * submits once. It still cannot be published before the property is approved (see approve()).
     */
    public function submit(RentalListing $listing, User $owner): RentalListing
    {
        return $this->transitionWithEligibleRentable(
            $listing,
            $owner,
            [RentalListingStatus::Draft, RentalListingStatus::Rejected],
            RentalListingStatus::PendingReview,
            ['submitted_at' => now(), 'rejection_reason' => null, 'reviewed_by' => null, 'reviewed_at' => null],
            allowPendingProperty: true,
        );
    }

    public function approve(RentalListing $listing, User $admin): RentalListing
    {
        return $this->notifyOwner($this->transitionWithEligibleRentable(
            $listing,
            $admin,
            [RentalListingStatus::PendingReview],
            RentalListingStatus::Published,
            ['published_at' => now(), 'reviewed_by' => $admin->id, 'reviewed_at' => now(), 'rejection_reason' => null],
            'listing.approved',
        ), 'listing.approved', 'Listing published', 'is now published and visible to students.');
    }

    public function reject(RentalListing $listing, User $admin, string $reason): RentalListing
    {
        return $this->notifyOwner($this->transition(
            $listing,
            $admin,
            [RentalListingStatus::PendingReview],
            RentalListingStatus::Rejected,
            ['reviewed_by' => $admin->id, 'reviewed_at' => now(), 'rejection_reason' => $reason],
            'listing.rejected',
            $reason,
        ), 'listing.rejected', 'Listing not approved', "was not approved: {$reason} Edit it and submit it again.");
    }

    public function suspend(RentalListing $listing, User $admin, string $reason): RentalListing
    {
        return $this->notifyOwner($this->transition(
            $listing,
            $admin,
            [RentalListingStatus::Published],
            RentalListingStatus::Paused,
            ['reviewed_by' => $admin->id, 'reviewed_at' => now()],
            'listing.suspended',
            $reason,
        ), 'listing.suspended', 'Listing suspended', "was suspended by MAKANZA: {$reason}");
    }

    public function restore(RentalListing $listing, User $admin): RentalListing
    {
        return DB::transaction(function () use ($listing, $admin): RentalListing {
            $locked = RentalListing::query()->lockForUpdate()->findOrFail($listing->id);
            if (! $this->isSuspendedByAdmin($locked)) {
                $this->invalidTransition();
            }

            return $this->transitionWithEligibleRentable(
                $locked,
                $admin,
                [RentalListingStatus::Paused],
                RentalListingStatus::Published,
                ['reviewed_by' => $admin->id, 'reviewed_at' => now()],
                'listing.restored',
            );
        });
    }

    public function pause(RentalListing $listing, User $owner): RentalListing
    {
        return $this->transition($listing, $owner, [RentalListingStatus::Published], RentalListingStatus::Paused, [], 'listing.paused');
    }

    /** Only the admin restore path may republish a listing an admin suspended (BE-5, D59). */
    public function resume(RentalListing $listing, User $owner): RentalListing
    {
        return DB::transaction(function () use ($listing, $owner): RentalListing {
            $locked = RentalListing::query()->lockForUpdate()->findOrFail($listing->id);
            if ($this->isSuspendedByAdmin($locked)) {
                $this->invalidTransition();
            }
            $this->assertAvailableForResume($locked);

            return $this->transitionWithEligibleRentable(
                $locked,
                $owner,
                [RentalListingStatus::Paused],
                RentalListingStatus::Published,
                [],
                'listing.resumed',
            );
        });
    }

    public function archive(RentalListing $listing, User $owner): RentalListing
    {
        return $this->transition(
            $listing,
            $owner,
            [RentalListingStatus::Draft, RentalListingStatus::Rejected, RentalListingStatus::Paused, RentalListingStatus::Published],
            RentalListingStatus::Archived,
            ['archived_at' => now()],
            'listing.archived',
        );
    }

    /** The listing is paused by the system when its rentable is rented (D28). */
    public function systemPauseForRental(RentalListing $listing, ?User $actor = null): RentalListing
    {
        return DB::transaction(function () use ($listing, $actor): RentalListing {
            $locked = RentalListing::query()->lockForUpdate()->findOrFail($listing->id);
            if ($locked->status !== RentalListingStatus::Published) {
                return $locked;
            }

            $locked->status = RentalListingStatus::Paused;
            $locked->save();
            $this->recordStatus($locked, RentalListingStatus::Published, RentalListingStatus::Paused, $actor, 'The rentable is reserved or occupied.');
            $this->auditLogger->record('listing.system_paused', $locked, ['status' => 'published'], ['status' => 'paused'], $actor);

            return $locked->refresh();
        });
    }

    public function pausePublishedForProperty(Property $property, ?User $actor = null, string $note = 'Property is no longer eligible for listings.'): void
    {
        $listings = RentalListing::query()->where('status', RentalListingStatus::Published)->whereHas('unit', fn ($query) => $query->where('property_id', $property->id))->lockForUpdate()->get();

        foreach ($listings as $listing) {
            $from = $listing->status;
            $listing->status = RentalListingStatus::Paused;
            $listing->save();
            $this->recordStatus($listing, $from, RentalListingStatus::Paused, $actor, $note);
            $this->auditLogger->record('listing.system_paused', $listing, ['status' => $from->value], ['status' => RentalListingStatus::Paused->value], $actor);
        }
    }

    /**
     * When the property is rejected (or its approval revoked), listings awaiting review go back to draft so the
     * owner can edit them and submit them again with the property.
     */
    public function returnPendingToDraftForProperty(Property $property, ?User $actor = null, string $note = 'The property was rejected.'): void
    {
        $listings = RentalListing::query()->where('status', RentalListingStatus::PendingReview)->whereHas('unit', fn ($query) => $query->where('property_id', $property->id))->lockForUpdate()->get();

        foreach ($listings as $listing) {
            $listing->forceFill(['status' => RentalListingStatus::Draft, 'submitted_at' => null])->save();
            $this->recordStatus($listing, RentalListingStatus::PendingReview, RentalListingStatus::Draft, $actor, $note);
            $this->auditLogger->record('listing.returned_to_draft', $listing, ['status' => RentalListingStatus::PendingReview->value], ['status' => RentalListingStatus::Draft->value], $actor);
        }
    }

    public function assertCanArchiveUnit(PropertyUnit $unit): void
    {
        $hasListing = RentalListing::query()->where('unit_id', $unit->id)->nonTerminal()->exists();
        $hasRental = Schema::hasTable('rentals') && DB::table('rentals')->where('unit_id', $unit->id)->whereIn('status', ['upcoming', 'active'])->exists();
        $this->throwIfOccupied($hasListing || $hasRental, 'The unit has a non-terminal listing or rental and cannot be archived.');
    }

    public function assertCanArchiveRoom(Room $room): void
    {
        $bedIds = Bed::query()->select('id')->where('room_id', $room->id);
        $hasListing = RentalListing::query()->where('unit_id', $room->unit_id)->nonTerminal()->where(function ($query) use ($room, $bedIds): void {
            $query->where(fn ($roomQuery) => $roomQuery->where('rentable_type', 'room')->where('rentable_id', $room->id))
                ->orWhere(fn ($bedQuery) => $bedQuery->where('rentable_type', 'bed')->whereIn('rentable_id', $bedIds));
        })->exists();
        $hasRental = Schema::hasTable('rentals') && DB::table('rentals')->where('unit_id', $room->unit_id)->whereIn('status', ['upcoming', 'active'])->where(function ($query) use ($room, $bedIds): void {
            $query->where(fn ($roomQuery) => $roomQuery->where('rentable_type', 'room')->where('rentable_id', $room->id))
                ->orWhere(fn ($bedQuery) => $bedQuery->where('rentable_type', 'bed')->whereIn('rentable_id', $bedIds));
        })->exists();
        $this->throwIfOccupied($hasListing || $hasRental, 'The room has a non-terminal listing or rental and cannot be archived.');
    }

    public function assertCanArchiveBed(Bed $bed): void
    {
        $unitId = $bed->room->unit_id;
        $hasListing = RentalListing::query()->where('rentable_type', 'bed')->where('rentable_id', $bed->id)->nonTerminal()->exists();
        $hasRental = Schema::hasTable('rentals') && DB::table('rentals')->where('unit_id', $unitId)->where('rentable_type', 'bed')->where('rentable_id', $bed->id)->whereIn('status', ['upcoming', 'active'])->exists();
        $this->throwIfOccupied($hasListing || $hasRental, 'The bed has a non-terminal listing or rental and cannot be archived.');
    }

    /** @param list<RentalListingStatus> $allowedFrom
     * @param  array<string, mixed>  $changes
     */
    private function transitionWithEligibleRentable(
        RentalListing $listing,
        User $actor,
        array $allowedFrom,
        RentalListingStatus $to,
        array $changes,
        ?string $action = null,
        bool $allowPendingProperty = false,
    ): RentalListing {
        return DB::transaction(function () use ($listing, $actor, $allowedFrom, $to, $changes, $action, $allowPendingProperty): RentalListing {
            $unlocked = RentalListing::query()->findOrFail($listing->id);
            [$property, $unit, $rentable] = $this->lockRentableForOwner($unlocked->rentable_type, $unlocked->rentable_id, $unlocked->createdBy);
            $this->assertPropertyAndRentableWritable($property, $unit, $rentable);
            $eligibleApproval = $allowPendingProperty
                ? [PropertyApprovalStatus::Approved, PropertyApprovalStatus::Pending]
                : [PropertyApprovalStatus::Approved];
            if (! in_array($property->approval_status, $eligibleApproval, true)) {
                throw new ApiException('property_not_approved', $allowPendingProperty
                    ? 'The property was rejected. Resubmit the property before submitting its listing.'
                    : 'The property must be approved before its listing can be published.', 422);
            }
            $this->assertModeMatches($unlocked->rentable_type, $unit);
            $this->assertHasImage($property, $unit);
            $this->assertCurrencyActive($unlocked->currency_code);
            $this->assertRentalPeriodAllowed($unlocked->rental_period);

            return $this->transition($unlocked, $actor, $allowedFrom, $to, $changes, $action);
        });
    }

    /** @param list<RentalListingStatus> $allowedFrom
     * @param  array<string, mixed>  $changes
     */
    private function transition(
        RentalListing $listing,
        User $actor,
        array $allowedFrom,
        RentalListingStatus $to,
        array $changes,
        ?string $action = null,
        ?string $note = null,
    ): RentalListing {
        return DB::transaction(function () use ($listing, $actor, $allowedFrom, $to, $changes, $action, $note): RentalListing {
            $locked = RentalListing::query()->lockForUpdate()->findOrFail($listing->id);
            if (! in_array($locked->status, $allowedFrom, true)) {
                $this->invalidTransition();
            }

            $from = $locked->status;
            $locked->forceFill(['status' => $to] + $changes)->save();
            $this->recordStatus($locked, $from, $to, $actor, $note);
            $this->auditLogger->record($action ?? 'listing.status_changed', $locked, ['status' => $from->value], ['status' => $to->value] + $changes, $actor);

            return $locked->refresh();
        });
    }

    /** @return array{Property, PropertyUnit, Model} */
    private function lockRentableForOwner(string $type, int $id, User $owner): array
    {
        $initial = match ($type) {
            'unit' => PropertyUnit::query()->findOrFail($id),
            'room' => Room::query()->findOrFail($id),
            'bed' => Bed::query()->findOrFail($id),
            default => throw new ApiException('rental_mode_conflict', 'The rentable type is not supported.', 422),
        };
        $unitId = match ($type) {
            'unit' => $initial->id,
            'room' => $initial->unit_id,
            'bed' => $initial->room()->value('unit_id'),
        };
        $unitForProperty = PropertyUnit::query()->findOrFail($unitId);
        $property = Property::query()->lockForUpdate()->findOrFail($unitForProperty->property_id);
        if ((int) $property->landlord_id !== $owner->id) {
            throw (new ModelNotFoundException)->setModel(Property::class, [$property->id]);
        }

        $unit = PropertyUnit::query()->lockForUpdate()->findOrFail($unitId);
        if ($type === 'bed') {
            Room::query()->where('unit_id', $unit->id)->lockForUpdate()->findOrFail($initial->room_id);
        }
        $rentable = match ($type) {
            'unit' => $unit,
            'room' => Room::query()->where('unit_id', $unit->id)->lockForUpdate()->findOrFail($id),
            'bed' => Bed::query()->whereHas('room', fn ($query) => $query->where('unit_id', $unit->id))->lockForUpdate()->findOrFail($id),
        };

        return [$property, $unit, $rentable];
    }

    private function assertPropertyAndRentableWritable(Property $property, PropertyUnit $unit, Model $rentable): void
    {
        if ($property->status !== RecordStatus::Active || $unit->status !== RecordStatus::Active || ($rentable instanceof Room || $rentable instanceof Bed) && $rentable->status !== RecordStatus::Active) {
            throw new ApiException('rentable_unavailable', 'The selected rentable is inactive or archived.', 422);
        }
    }

    private function assertModeMatches(string $type, PropertyUnit $unit): void
    {
        $expected = match ($type) {
            'unit' => RentalMode::WholeUnit,
            'room' => RentalMode::PerRoom,
            'bed' => RentalMode::PerBed,
            default => null,
        };
        if ($expected === null || $unit->rental_mode !== $expected) {
            throw new ApiException('rental_mode_conflict', 'The rentable type does not match the unit rental mode.', 422);
        }
    }

    private function assertCurrencyActive(string $currencyCode): void
    {
        if (! DB::table('currencies')->where('code', $currencyCode)->where('is_active', true)->exists()) {
            throw ValidationException::withMessages(['currency_code' => ['The selected currency is not active.']]);
        }
    }

    private function assertRentalPeriodAllowed(string $period): void
    {
        $allowedPeriods = Setting::query()->find('rental.allowed_periods')?->value;
        if (is_array($allowedPeriods) && ! in_array($period, $allowedPeriods, true)) {
            throw ValidationException::withMessages(['rental_period' => ['The selected rental period is disabled by platform settings.']]);
        }
    }

    private function assertHasImage(Property $property, PropertyUnit $unit): void
    {
        $hasImage = DB::table('property_images')->where('property_id', $property->id)
            ->where(fn ($query) => $query->whereNull('unit_id')->orWhere('unit_id', $unit->id))->exists();
        if (! $hasImage) {
            throw ValidationException::withMessages(['images' => ['At least one property image is required before submitting a listing.']]);
        }
    }

    /**
     * Whether a paused listing was paused by an admin suspend. Only the latest pause action counts, so edits
     * or other audit events after the suspend do not change who paused it.
     */
    private function isSuspendedByAdmin(RentalListing $listing): bool
    {
        if ($listing->status !== RentalListingStatus::Paused) {
            return false;
        }

        $lastPauseAction = DB::table('audit_logs')
            ->where('auditable_type', 'listing')
            ->where('auditable_id', $listing->id)
            ->whereIn('action', ['listing.suspended', 'listing.paused', 'listing.system_paused'])
            ->orderByDesc('id')
            ->value('action');

        return $lastPauseAction === 'listing.suspended';
    }

    private function assertAvailableForResume(RentalListing $listing): void
    {
        if (Schema::hasTable('rentals') && DB::table('rentals')->where('unit_id', $listing->unit_id)->where('rentable_type', $listing->rentable_type)->where('rentable_id', $listing->rentable_id)->whereIn('status', ['upcoming', 'active'])->exists()) {
            throw new ApiException('rentable_unavailable', 'The rentable is reserved or occupied.', 422);
        }
    }

    private function uniqueSlug(string $title, string $type, int $rentableId): string
    {
        $base = Str::slug($title).'-'.$type.'-'.$rentableId;
        if (RentalListing::query()->where('slug', $base)->exists()) {
            return $base.'-'.Str::lower(Str::random(8));
        }

        return $base;
    }

    /** Tell the listing's owner about an admin decision; returns the listing for chaining. */
    private function notifyOwner(RentalListing $listing, string $type, string $title, string $sentence): RentalListing
    {
        $this->notifier->send($listing->createdBy, $type, $title, "\"{$listing->title}\" {$sentence}", [
            'listing_id' => $listing->id,
            'property_id' => $listing->unit?->property_id,
        ]);

        return $listing;
    }

    private function recordStatus(RentalListing $listing, RentalListingStatus $from, RentalListingStatus $to, ?User $actor, ?string $note = null): void
    {
        $this->historyRecorder->record($listing, $from->value, $to->value, $actor?->id, $note, 'listing');
    }

    private function invalidTransition(): never
    {
        throw new ApiException('invalid_transition', 'The listing status transition is not allowed.', 422);
    }

    private function throwIfOccupied(bool $hasActivity, string $message): void
    {
        if ($hasActivity) {
            throw new ApiException('conflict', $message, 409);
        }
    }
}
