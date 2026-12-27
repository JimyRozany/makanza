<?php

namespace App\Services;

use App\Enums\SubscriptionStatus;
use App\Models\Plan;
use App\Models\RentalListing;
use App\Models\User;
use Illuminate\Support\Facades\DB;

/**
 * Stage R D95: the default search order uses the advertiser's plan `priority_tier` (0–4), copied onto
 * `rental_listings.priority_tier` when a listing is created, when the advertiser's subscription changes or ends,
 * and when an admin edits plans. A grace period keeps the paid tier.
 */
class ListingPriority
{
    public function __construct(private PlanResolver $plans) {}

    public function tierFor(User $user): int
    {
        return (int) ($this->plans->effectivePlan($user)?->priority_tier ?? 0);
    }

    /** `updated_at` is left alone: the tier is derived data, not an edit of the listing. */
    public function syncOwner(User $user): void
    {
        RentalListing::query()->where('created_by', $user->id)->toBase()->update(['priority_tier' => $this->tierFor($user)]);
    }

    /** After a plan edit: every listing gets its owner's current tier (one statement, MySQL and SQLite). */
    public function syncAll(): void
    {
        $default = (int) (Plan::query()->where('is_default', true)->value('priority_tier') ?? 0);
        $open = "'".SubscriptionStatus::Active->value."', '".SubscriptionStatus::Grace->value."'";
        $tier = 'SELECT plans.priority_tier FROM subscriptions INNER JOIN plans ON plans.id = subscriptions.plan_id'
            .' WHERE subscriptions.user_id = rental_listings.created_by AND subscriptions.status IN ('.$open.') LIMIT 1';

        RentalListing::query()->toBase()->update(['priority_tier' => DB::raw("COALESCE(({$tier}), {$default})")]);
    }
}
