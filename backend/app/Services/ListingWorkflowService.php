<?php

namespace App\Services;

use App\Enums\BookingStatus;
use App\Enums\ListingAudience;
use App\Enums\ListingPurpose;
use App\Enums\PropertyCategory;
use App\Enums\RecordStatus;
use App\Enums\RentalListingStatus;
use App\Enums\RentalMode;
use App\Enums\RentalStatus;
use App\Exceptions\ApiException;
use App\Models\Bed;
use App\Models\Booking;
use App\Models\Property;
use App\Models\PropertyType;
use App\Models\PropertyUnit;
use App\Models\Rental;
use App\Models\RentalListing;
use App\Models\Room;
use App\Models\User;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/**
 * Stage R listing workflow (D93, D101–D103, D110):
 *  - a listing is the offer (sale or rent) on a property's hidden unit; one non-terminal listing per purpose
 *  - allowed purpose/audience/mode combinations come from the property type (category, allows_room_rental)
 *  - only listings are reviewed (no property approval); a published edit stays live and, except for price and
 *    availability, raises `edited_needs_review` for the admin (post-moderation)
 *  - submit/resume/renew pass the advertiser gate (route middleware) and the plan quota (`ListingQuota`, R5)
 */
class ListingWorkflowService
{
    /** Fields a published listing may change without a new review (D103). */
    private const LIVE_FIELDS = ['price_amount', 'price_negotiable', 'payment_method', 'installment_details', 'deposit_amount', 'available_from', 'available_until', 'contact_phone', 'contact_whatsapp'];

    /** Fields that may change only before the listing is first submitted. */
    private const SHAPE_FIELDS = ['audience', 'rental_mode'];

    public function __construct(
        private StatusHistoryRecorder $historyRecorder,
        private AuditLogger $auditLogger,
        private Notifier $notifier,
        private PropertyService $properties,
        private RentableAvailability $availability,
        private ListingQuota $quota,
        private ListingPriority $priority,
    ) {}

    /** @param array<string, mixed> $data validated CreateListingRequest data */
    public function createDraft(User $owner, array $data): RentalListing
    {
        try {
            return DB::transaction(function () use ($owner, $data): RentalListing {
                $property = $this->lockOwnedProperty((int) $data['property_id'], $owner);
                if ($property->isArchived()) {
                    throw new ApiException('property_archived', 'Restore the property before adding a listing.', 422);
                }
                $unit = $this->properties->unitOf($property);
                $purpose = ListingPurpose::from($data['purpose']);
                $audience = $purpose === ListingPurpose::Rent ? ListingAudience::from($data['audience']) : null;
                $mode = $purpose === ListingPurpose::Rent ? RentalMode::from($data['rental_mode'] ?? RentalMode::WholeUnit->value) : RentalMode::WholeUnit;
                $this->assertCombination($property->propertyType, $purpose, $audience, $mode);
                $this->assertCurrencyActive($data['currency_code']);
                if ($purpose === ListingPurpose::Rent) {
                    $this->setUnitMode($unit, $mode);
                }

                $listing = new RentalListing(collect($data)->except(['property_id', 'purpose', 'rental_mode'])->all());
                $listing->purpose = $purpose;
                $listing->audience = $audience;
                $listing->unit_id = $unit->id;
                $listing->created_by = $owner->id;
                $listing->status = RentalListingStatus::Draft;
                $listing->priority_tier = $this->priority->tierFor($owner);
                $listing->price_amount = $mode === RentalMode::WholeUnit ? $data['price_amount'] : ($this->lowestPlacePrice($unit, $mode) ?? $data['price_amount'] ?? '0');
                $listing->slug = $this->uniqueSlug($data['title'], $purpose, $unit->id);
                $listing->save();
                $this->auditLogger->recordCreated('listing.created', $listing, $owner);

                return $listing->refresh();
            });
        } catch (UniqueConstraintViolationException) {
            throw new ApiException('conflict', 'This property already has an open listing for this purpose.', 409);
        }
    }

    /** @param array<string, mixed> $data validated SaveListingRequest data */
    public function update(RentalListing $listing, User $owner, array $data): RentalListing
    {
        return DB::transaction(function () use ($listing, $owner, $data): RentalListing {
            $locked = RentalListing::query()->lockForUpdate()->findOrFail($listing->id);
            if ((int) $locked->created_by !== $owner->id) {
                throw (new ModelNotFoundException)->setModel(RentalListing::class, [$locked->id]);
            }
            if (! $locked->status->isEditable()) {
                $this->invalidTransition();
            }
            $beforeFirstSubmit = in_array($locked->status, [RentalListingStatus::Draft, RentalListingStatus::Rejected], true);
            $shapeChanges = array_intersect_key($data, array_flip(self::SHAPE_FIELDS));
            if ($shapeChanges && ! $beforeFirstSubmit && $this->changes($locked, $shapeChanges)) {
                throw ValidationException::withMessages(array_map(fn () => [__('This can only change while the listing is a draft or rejected.')], $shapeChanges));
            }
            if (isset($data['currency_code'])) {
                $this->assertCurrencyActive($data['currency_code']);
            }
            $unit = PropertyUnit::query()->lockForUpdate()->findOrFail($locked->unit_id);
            $property = Property::query()->with('propertyType')->findOrFail($unit->property_id);
            if ($locked->purpose === ListingPurpose::Rent && $shapeChanges) {
                $audience = isset($data['audience']) ? ListingAudience::from($data['audience']) : $locked->audience;
                $mode = isset($data['rental_mode']) ? RentalMode::from($data['rental_mode']) : $unit->rental_mode;
                $this->assertCombination($property->propertyType, ListingPurpose::Rent, $audience, $mode);
                $this->setUnitMode($unit, $mode);
            }
            $availableFrom = $data['available_from'] ?? $locked->available_from?->toDateString();
            $availableUntil = array_key_exists('available_until', $data) ? $data['available_until'] : $locked->available_until?->toDateString();
            if ($availableFrom !== null && $availableUntil !== null && $availableUntil < $availableFrom) {
                throw ValidationException::withMessages(['available_until' => [__('The available until date must be after or equal to the available from date.')]]);
            }

            $oldValues = $locked->attributesToArray();
            $from = $locked->status;
            $reviewedChanges = $this->changes($locked, array_diff_key($data, array_flip(array_merge(self::LIVE_FIELDS, self::SHAPE_FIELDS))));
            $locked->fill(collect($data)->except('rental_mode')->all());
            if ($locked->isPerPlace()) {
                $locked->price_amount = $this->lowestPlacePrice($unit, $unit->rental_mode) ?? $locked->price_amount;
            }
            if ($from === RentalListingStatus::Rejected) {
                $locked->status = RentalListingStatus::Draft;
                $locked->rejection_reason = null;
            }
            if (in_array($from, [RentalListingStatus::Published, RentalListingStatus::Paused], true) && $reviewedChanges) {
                $locked->edited_needs_review = true;
                $locked->edited_at = now();
            }
            if ($from === RentalListingStatus::Expired && $locked->isDirty()) {
                $locked->edited_at = now();
            }
            $locked->save();
            if ($from === RentalListingStatus::Rejected) {
                $this->recordStatus($locked, $from, RentalListingStatus::Draft, $owner, 'Owner revised the rejected listing.');
            }
            $this->auditLogger->recordUpdated('listing.updated', $locked, $oldValues, $owner);

            return $locked->refresh();
        });
    }

    public function submit(RentalListing $listing, User $owner): RentalListing
    {
        return $this->transitionWhenEligible(
            $listing,
            $owner,
            [RentalListingStatus::Draft, RentalListingStatus::Rejected],
            RentalListingStatus::PendingReview,
            ['submitted_at' => now(), 'rejection_reason' => null, 'reviewed_by' => null, 'reviewed_at' => null],
            'listing.submitted',
            occupiesSlot: true,
        );
    }

    public function approve(RentalListing $listing, User $admin): RentalListing
    {
        $published = $this->transitionWhenEligible(
            $listing,
            $admin,
            [RentalListingStatus::PendingReview],
            RentalListingStatus::Published,
            ['published_at' => now(), 'reviewed_by' => $admin->id, 'reviewed_at' => now(), 'rejection_reason' => null, 'edited_needs_review' => false],
            'listing.approved',
            occupiesSlot: true,
            expiresFor: true,
        );

        return $this->notifyOwner($published, 'listing.approved', 'Listing published', 'is now published and visible on MAKANZA.');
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

            return $this->transitionWhenEligible($locked, $admin, [RentalListingStatus::Paused], RentalListingStatus::Published, ['reviewed_by' => $admin->id, 'reviewed_at' => now()], 'listing.restored');
        });
    }

    /** Post-moderation (D103): the admin looked at a published edit. */
    public function markEditReviewed(RentalListing $listing, User $admin): RentalListing
    {
        return DB::transaction(function () use ($listing, $admin): RentalListing {
            $locked = RentalListing::query()->lockForUpdate()->findOrFail($listing->id);
            if (! $locked->edited_needs_review) {
                $this->invalidTransition();
            }
            $locked->forceFill(['edited_needs_review' => false, 'reviewed_by' => $admin->id, 'reviewed_at' => now()])->save();
            $this->auditLogger->record('listing.edit_reviewed', $locked, ['edited_needs_review' => true], ['edited_needs_review' => false], $admin);

            return $locked->refresh();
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
            if ($locked->status === RentalListingStatus::Paused && ! $this->hasFreePlace($locked)) {
                throw new ApiException('rentable_unavailable', 'Every place of this listing is reserved or occupied.', 422);
            }

            return $this->transitionWhenEligible($locked, $owner, [RentalListingStatus::Paused], RentalListingStatus::Published, ['plan_paused_at' => null], 'listing.resumed', occupiesSlot: true);
        });
    }

    /** D102: an expired listing comes back as published, or for review when it was edited after it expired. */
    public function renew(RentalListing $listing, User $owner): RentalListing
    {
        return DB::transaction(function () use ($listing, $owner): RentalListing {
            $locked = RentalListing::query()->lockForUpdate()->findOrFail($listing->id);
            $edited = $locked->edited_at !== null && ($locked->expires_at === null || $locked->edited_at->greaterThan($locked->expires_at));

            return $edited
                ? $this->transitionWhenEligible($locked, $owner, [RentalListingStatus::Expired], RentalListingStatus::PendingReview, ['submitted_at' => now(), 'reviewed_by' => null, 'reviewed_at' => null], 'listing.renewed', occupiesSlot: true)
                : $this->transitionWhenEligible($locked, $owner, [RentalListingStatus::Expired], RentalListingStatus::Published, ['published_at' => now()], 'listing.renewed', occupiesSlot: true, expiresFor: true);
        });
    }

    /** The owner sold or rented the property outside MAKANZA (D102). Closed is final; the slot frees up. */
    public function close(RentalListing $listing, User $owner): RentalListing
    {
        $note = $listing->purpose === ListingPurpose::Sale ? 'Closed by the owner: sold.' : 'Closed by the owner: rented.';

        return $this->transition($listing, $owner, [RentalListingStatus::Published, RentalListingStatus::Paused], RentalListingStatus::Closed, [], 'listing.closed', $note);
    }

    public function archive(RentalListing $listing, User $owner): RentalListing
    {
        return $this->transition(
            $listing,
            $owner,
            [RentalListingStatus::Draft, RentalListingStatus::Rejected, RentalListingStatus::Paused, RentalListingStatus::Published, RentalListingStatus::Expired],
            RentalListingStatus::Archived,
            ['archived_at' => now()],
            'listing.archived',
        );
    }

    /**
     * After a booking is completed (D28, D110 (3)): a whole-unit listing pauses while the place is taken; a per-room
     * or per-bed listing stays published while a place is free and closes once none is left.
     */
    public function afterRentalCreated(RentalListing $listing, ?User $actor = null): RentalListing
    {
        return DB::transaction(function () use ($listing, $actor): RentalListing {
            $locked = RentalListing::query()->lockForUpdate()->findOrFail($listing->id);
            if ($locked->status !== RentalListingStatus::Published) {
                return $locked;
            }
            if (! $locked->isPerPlace()) {
                $locked->status = RentalListingStatus::Paused;
                $locked->save();
                $this->recordStatus($locked, RentalListingStatus::Published, RentalListingStatus::Paused, $actor, 'The place is reserved or occupied.');
                $this->auditLogger->record('listing.system_paused', $locked, ['status' => 'published'], ['status' => 'paused'], $actor);

                return $locked->refresh();
            }
            if ($this->hasFreePlace($locked)) {
                return $locked;
            }
            $locked->status = RentalListingStatus::Closed;
            $locked->save();
            $this->recordStatus($locked, RentalListingStatus::Published, RentalListingStatus::Closed, $actor, 'No free place is left.');
            $this->auditLogger->record('listing.system_closed', $locked, ['status' => 'published'], ['status' => 'closed'], $actor);

            return $locked->refresh();
        });
    }

    /** Archiving a property takes its published listings offline. */
    /** Stage R D98: the plan limit went down; the listing waits, paused, for the next subscription. System action. */
    public function pauseForPlan(RentalListing $listing): void
    {
        DB::transaction(function () use ($listing): void {
            $locked = RentalListing::query()->lockForUpdate()->find($listing->id);
            if ($locked === null || $locked->status !== RentalListingStatus::Published) {
                return;
            }
            $locked->forceFill(['status' => RentalListingStatus::Paused, 'plan_paused_at' => now()])->save();
            $this->recordStatus($locked, RentalListingStatus::Published, RentalListingStatus::Paused, null, 'Paused: the plan allows fewer active listings.');
            $this->auditLogger->record('listing.system_paused', $locked, ['status' => 'published'], ['status' => 'paused', 'plan_paused_at' => $locked->plan_paused_at?->toIso8601String()]);
        });
    }

    /**
     * Stage R D98: after a subscription is approved, listings paused by the plan come back (most recently published
     * first) while the new limit allows. A listing that can no longer be published stays paused.
     */
    public function restorePlanPaused(User $owner, User $actor): int
    {
        $restored = 0;
        $ids = RentalListing::query()->where('created_by', $owner->id)->where('status', RentalListingStatus::Paused->value)
            ->whereNotNull('plan_paused_at')->orderByDesc('published_at')->orderByDesc('id')->pluck('id');
        foreach ($ids as $id) {
            try {
                $this->transitionWhenEligible(RentalListing::query()->findOrFail($id), $actor, [RentalListingStatus::Paused], RentalListingStatus::Published, ['plan_paused_at' => null], 'listing.plan_restored', occupiesSlot: true, expiresFor: true);
                $restored++;
            } catch (ApiException $exception) {
                if ($exception->getErrorCode() === 'plan_limit_reached') {
                    break;
                }
            } catch (ValidationException) {
                continue;
            }
        }

        return $restored;
    }

    /** A paid plan has no listing expiry (D92): clear it on the owner's published listings when the plan has none. */
    public function clearExpiryFor(User $owner, ?\DateTimeInterface $planExpiry): void
    {
        if ($planExpiry !== null) {
            return;
        }
        RentalListing::query()->where('created_by', $owner->id)->where('status', RentalListingStatus::Published->value)
            ->whereNotNull('expires_at')->update(['expires_at' => null]);
    }

    /**
     * Back on Free (D98): the listings that stay published start the Free period now.
     *
     * @param  list<int>  $listingIds
     */
    public function startExpiryFor(array $listingIds, ?\DateTimeInterface $expiresAt): void
    {
        if ($expiresAt === null || $listingIds === []) {
            return;
        }
        RentalListing::query()->whereKey($listingIds)->where('status', RentalListingStatus::Published->value)
            ->whereNull('expires_at')->update(['expires_at' => $expiresAt]);
    }

    /** Scheduled (D92): a Free listing past its `expires_at` becomes `expired`; renewable in one click (D102). */
    public function expireDue(): int
    {
        $count = 0;
        foreach (RentalListing::query()->where('status', RentalListingStatus::Published->value)->whereNotNull('expires_at')->where('expires_at', '<=', now())->pluck('id') as $id) {
            $expired = DB::transaction(function () use ($id): ?RentalListing {
                $locked = RentalListing::query()->lockForUpdate()->find($id);
                if ($locked === null || $locked->status !== RentalListingStatus::Published || $locked->expires_at === null || $locked->expires_at->isFuture()) {
                    return null;
                }
                $locked->forceFill(['status' => RentalListingStatus::Expired])->save();
                $this->recordStatus($locked, RentalListingStatus::Published, RentalListingStatus::Expired, null, 'The Free plan listing period ended.');
                $this->auditLogger->record('listing.expired', $locked, ['status' => 'published'], ['status' => 'expired']);

                return $locked;
            });
            if ($expired !== null) {
                $this->notifyOwner($expired->load('createdBy', 'unit'), 'listing.expired', 'Listing expired', 'has expired after the Free plan period. Renew it in one click.');
                $count++;
            }
        }

        return $count;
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

    /** Keep a per-room/per-bed listing's price at its lowest place price (D93) after a room or bed changes. */
    public function syncPlacePrice(PropertyUnit $unit): void
    {
        if ($unit->rental_mode === RentalMode::WholeUnit) {
            return;
        }
        $lowest = $this->lowestPlacePrice($unit, $unit->rental_mode);
        if ($lowest === null) {
            return;
        }
        RentalListing::query()->where('unit_id', $unit->id)->where('purpose', ListingPurpose::Rent)->nonTerminal()
            ->update(['price_amount' => $lowest]);
    }

    public function assertCanArchiveRoom(Room $room): void
    {
        $bedIds = Bed::query()->where('room_id', $room->id)->pluck('id')->all();
        $taken = $this->placeTaken('room', [$room->id]) || ($bedIds && $this->placeTaken('bed', $bedIds));
        $this->throwIfOccupied($taken, 'The room has an open booking or rental and cannot be archived.');
    }

    public function assertCanArchiveBed(Bed $bed): void
    {
        $this->throwIfOccupied($this->placeTaken('bed', [$bed->id]), 'The bed has an open booking or rental and cannot be archived.');
    }

    /**
     * D102 matrix: residential → sale, or rent for family/student; commercial → sale, or rent for commercial.
     * Per-room/per-bed only for student rent on a type that allows room rental.
     */
    public function assertCombination(?PropertyType $type, ListingPurpose $purpose, ?ListingAudience $audience, RentalMode $mode): void
    {
        $category = $type?->category ?? PropertyCategory::Residential;
        if ($purpose === ListingPurpose::Sale) {
            if ($mode !== RentalMode::WholeUnit) {
                throw ValidationException::withMessages(['rental_mode' => [__('A sale listing offers the whole property.')]]);
            }

            return;
        }
        if ($audience === null || ! in_array($audience, $category->rentAudiences(), true)) {
            throw ValidationException::withMessages(['audience' => [__('This audience is not available for this property type.')]]);
        }
        if ($mode !== RentalMode::WholeUnit && ($audience !== ListingAudience::Student || ! $type?->allows_room_rental)) {
            throw ValidationException::withMessages(['rental_mode' => [__('Rooms and beds can be rented separately only to students, on a type that allows it.')]]);
        }
    }

    /** Whether the listing has a free place (whole unit, or at least one free active priced room/bed). */
    public function hasFreePlace(RentalListing $listing): bool
    {
        return $this->availability->listingIsAvailable($listing);
    }

    /**
     * @param  list<RentalListingStatus>  $allowedFrom
     * @param  array<string, mixed>  $changes
     */
    private function transitionWhenEligible(
        RentalListing $listing,
        User $actor,
        array $allowedFrom,
        RentalListingStatus $to,
        array $changes,
        string $action,
        bool $occupiesSlot = false,
        bool $expiresFor = false,
    ): RentalListing {
        return DB::transaction(function () use ($listing, $actor, $allowedFrom, $to, $changes, $action, $occupiesSlot, $expiresFor): RentalListing {
            $unlocked = RentalListing::query()->findOrFail($listing->id);
            if (! in_array($unlocked->status, $allowedFrom, true)) {
                $this->invalidTransition();
            }
            $property = Property::query()->with('propertyType')->lockForUpdate()->findOrFail($unlocked->unit()->value('property_id'));
            $unit = PropertyUnit::query()->lockForUpdate()->findOrFail($unlocked->unit_id);
            if ($property->status !== RecordStatus::Active || $unit->status !== RecordStatus::Active) {
                throw new ApiException('rentable_unavailable', 'The property is archived.', 422);
            }
            $mode = $unlocked->purpose === ListingPurpose::Rent ? $unit->rental_mode : RentalMode::WholeUnit;
            $this->assertCombination($property->propertyType, $unlocked->purpose, $unlocked->audience, $mode);
            $this->assertHasImage($property);
            $this->assertCurrencyActive($unlocked->currency_code);
            if ($mode !== RentalMode::WholeUnit) {
                $lowest = $this->lowestPlacePrice($unit, $mode);
                if ($lowest === null) {
                    throw ValidationException::withMessages(['places' => [__('Add at least one room or bed with a price before submitting.')]]);
                }
                $changes['price_amount'] = $lowest;
            }
            if ($occupiesSlot) {
                $this->quota->assertCanOccupySlot(User::query()->findOrFail($unlocked->created_by), $unlocked);
            }
            if ($expiresFor) {
                $changes['expires_at'] = $this->quota->expiresAt(User::query()->findOrFail($unlocked->created_by));
            }

            return $this->transition($unlocked, $actor, $allowedFrom, $to, $changes, $action);
        });
    }

    /**
     * @param  list<RentalListingStatus>  $allowedFrom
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

    private function lockOwnedProperty(int $propertyId, User $owner): Property
    {
        $property = Property::query()->with('propertyType')->lockForUpdate()->find($propertyId);
        if (! $property || (int) $property->landlord_id !== $owner->id) {
            throw (new ModelNotFoundException)->setModel(Property::class, [$propertyId]);
        }

        return $property;
    }

    /** The rent listing's mode is stored on the hidden unit; it cannot change while a place is booked or rented. */
    private function setUnitMode(PropertyUnit $unit, RentalMode $mode): void
    {
        if ($unit->rental_mode === $mode) {
            return;
        }
        $hasRental = Rental::query()->where('unit_id', $unit->id)->whereIn('status', [RentalStatus::Upcoming, RentalStatus::Active])->exists();
        $hasBooking = Booking::query()->whereIn('status', BookingStatus::active())
            ->whereIn('rental_listing_id', RentalListing::query()->select('id')->where('unit_id', $unit->id))->exists();
        if ($hasRental || $hasBooking) {
            throw new ApiException('conflict', 'The rental mode cannot change while a place is booked or rented.', 409);
        }
        $unit->rental_mode = $mode;
        $unit->save();
    }

    /** Lowest price among the active rooms (per_room) or the active beds in active rooms (per_bed). */
    private function lowestPlacePrice(PropertyUnit $unit, ?RentalMode $mode): ?string
    {
        $price = match ($mode) {
            RentalMode::PerRoom => Room::query()->where('unit_id', $unit->id)->where('status', RecordStatus::Active)->whereNotNull('price_amount')->min('price_amount'),
            RentalMode::PerBed => Bed::query()->where('status', RecordStatus::Active)->whereNotNull('price_amount')
                ->whereHas('room', fn ($room) => $room->where('unit_id', $unit->id)->where('status', RecordStatus::Active))->min('price_amount'),
            default => null,
        };

        return $price === null ? null : (string) $price;
    }

    /** @param list<int> $ids */
    private function placeTaken(string $type, array $ids): bool
    {
        return Rental::query()->where('rentable_type', $type)->whereIn('rentable_id', $ids)->whereIn('status', [RentalStatus::Upcoming, RentalStatus::Active])->exists()
            || Booking::query()->where('rentable_type', $type)->whereIn('rentable_id', $ids)->whereIn('status', BookingStatus::active())->exists();
    }

    /** @param array<string, mixed> $data */
    private function changes(RentalListing $listing, array $data): bool
    {
        foreach ($data as $field => $value) {
            if ($field === 'rental_mode') {
                if ($value !== $listing->rentalMode()->value) {
                    return true;
                }

                continue;
            }
            $current = $listing->getAttribute($field);
            $current = $current instanceof \BackedEnum ? $current->value : ($current instanceof \DateTimeInterface ? $current->format('Y-m-d') : $current);
            if (is_array($current) || is_array($value) ? $current != $value : (string) $current !== (string) $value) {
                return true;
            }
        }

        return false;
    }

    private function assertCurrencyActive(string $currencyCode): void
    {
        if (! DB::table('currencies')->where('code', $currencyCode)->where('is_active', true)->exists()) {
            throw ValidationException::withMessages(['currency_code' => [__('The selected currency is not active.')]]);
        }
    }

    private function assertHasImage(Property $property): void
    {
        if (! DB::table('property_images')->where('property_id', $property->id)->exists()) {
            throw ValidationException::withMessages(['images' => [__('At least one property image is required before submitting a listing.')]]);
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

    private function uniqueSlug(string $title, ListingPurpose $purpose, int $unitId): string
    {
        $base = Str::slug($title).'-'.$purpose->value.'-'.$unitId;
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
