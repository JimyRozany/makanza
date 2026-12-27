<?php

namespace App\Services;

use App\Enums\RentalListingStatus;
use App\Exceptions\ApiException;
use App\Models\RentalListing;
use App\Models\User;
use Carbon\CarbonInterface;

/**
 * Plan quota for listings (D92, D110 (5)). A listing occupies a slot while it is pending review or published;
 * submit, approve, resume, renew and the restore after a renewal check the limit of the advertiser's effective plan.
 * The Free plan's listings are shown `listing_duration_days` (120) days, then expire.
 */
class ListingQuota
{
    public function __construct(private PlanResolver $plans) {}

    /** Throw `422 plan_limit_reached` when this listing would exceed the plan's active listings. Locks the owner row. */
    public function assertCanOccupySlot(User $owner, RentalListing $listing): void
    {
        User::query()->whereKey($owner->id)->lockForUpdate()->first();
        $plan = $this->plans->effectivePlan($owner);
        if ($plan === null) {
            return;
        }
        $used = $this->usedSlots($owner, $listing->id);
        if ($used >= $plan->listings_limit) {
            throw new ApiException('plan_limit_reached', "Your {$plan->name_en} plan allows {$plan->listings_limit} active listing(s). Upgrade your plan or pause another listing.", 422, [
                'plan' => $plan->key, 'limit' => $plan->listings_limit, 'used' => $used,
            ]);
        }
    }

    /** Listings pending review or published, created by the owner (optionally without one listing). */
    public function usedSlots(User $owner, ?int $exceptListingId = null): int
    {
        return RentalListing::query()
            ->where('created_by', $owner->id)
            ->whereIn('status', [RentalListingStatus::PendingReview->value, RentalListingStatus::Published->value])
            ->when($exceptListingId, fn ($q, $id) => $q->whereKeyNot($id))
            ->count();
    }

    /** When a listing published now should expire (Free plan: 120 days); null = no expiry. */
    public function expiresAt(User $owner): ?CarbonInterface
    {
        $days = $this->plans->effectivePlan($owner)?->listing_duration_days;

        return $days ? now()->addDays($days) : null;
    }
}
