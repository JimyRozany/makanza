<?php

namespace App\Services;

use App\Models\RentalListing;
use App\Models\User;
use Carbon\CarbonInterface;

/**
 * Plan quota hook for listings (D93, D110 (5)). Stage R R3 ships it as a no-op; R5 (subscriptions) checks the
 * active listings limit of the advertiser's plan and the Free plan's listing duration.
 */
class ListingQuota
{
    /** Throw when publishing/submitting this listing would exceed the advertiser's plan limit. */
    public function assertCanOccupySlot(User $owner, RentalListing $listing): void {}

    /** When a listing published now should expire (Free plan: 4 months); null = no expiry. */
    public function expiresAt(User $owner): ?CarbonInterface
    {
        return null;
    }
}
