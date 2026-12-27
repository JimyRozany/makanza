<?php

namespace App\Services;

use App\Enums\FeaturedSource;
use App\Enums\RentalListingStatus;
use App\Enums\SubscriptionStatus;
use App\Exceptions\ApiException;
use App\Models\Campaign;
use App\Models\ListingFeatureUse;
use App\Models\RentalListing;
use App\Models\Subscription;
use App\Models\User;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Support\Facades\DB;

/**
 * Listing-level featuring (Stage R D94). An active plan grants `featured_credits` per 30-day cycle; one credit puts
 * a published listing in the featured block for 7 days, starting now. Unused credits lapse at the cycle end and a
 * credit is not returned when the listing is paused. Admins feature without credits (alone or in a `featured`
 * campaign). Lock order: campaign → listing; user → subscription → listing.
 */
class ListingFeatureService
{
    public const CREDIT_DAYS = 7;

    public function __construct(private PlanResolver $plans, private AuditLogger $audit) {}

    /** @return array{total: int, used: int, remaining: int, cycle_started_at: ?string, cycle_ends_at: ?string} */
    public function credits(User $user): array
    {
        $subscription = $this->plans->current($user);

        return $this->creditsFor($subscription);
    }

    /** The advertiser spends one credit on their published listing. */
    public function useCredit(RentalListing $listing, User $owner): RentalListing
    {
        return DB::transaction(function () use ($listing, $owner): RentalListing {
            User::query()->whereKey($owner->id)->lockForUpdate()->first();
            $subscription = Subscription::query()->open()->where('user_id', $owner->id)->with('plan')->lockForUpdate()->first();
            $locked = RentalListing::query()->lockForUpdate()->findOrFail($listing->id);
            if ((int) $locked->created_by !== $owner->id) {
                throw (new ModelNotFoundException)->setModel(RentalListing::class, [$locked->id]);
            }
            if ($locked->status !== RentalListingStatus::Published) {
                throw new ApiException('invalid_transition', 'Only a published listing can be featured.', 422);
            }
            if ($locked->isFeatured()) {
                throw new ApiException('invalid_transition', 'This listing is already featured.', 422);
            }
            $credits = $this->creditsFor($subscription);
            if ($credits['remaining'] < 1) {
                throw new ApiException('feature_credits_exhausted', 'No featured credits are left in this plan cycle.', 422, [
                    'total' => $credits['total'], 'used' => $credits['used'],
                ]);
            }

            $old = $this->snapshot($locked);
            (new ListingFeatureUse)->forceFill([
                'subscription_id' => $subscription->id, 'listing_id' => $locked->id, 'user_id' => $owner->id,
                'starts_at' => now(), 'ends_at' => now()->addDays(self::CREDIT_DAYS),
            ])->save();
            $locked->forceFill([
                'featured_at' => now(), 'featured_until' => now()->addDays(self::CREDIT_DAYS),
                'featured_source' => FeaturedSource::Credit, 'featured_campaign_id' => null,
            ])->save();
            $this->audit->record('listing.featured', $locked, $old, $this->snapshot($locked), $owner);

            return $locked->refresh();
        });
    }

    /**
     * Admin placement (8.2 #44 moved to listings): optional end and `featured` campaign; inside an active campaign
     * with no explicit end the placement ends with the campaign. Only published listings are featured.
     */
    public function setFeatured(RentalListing $listing, bool $featured, User $actor, ?\DateTimeInterface $until = null, ?Campaign $campaign = null): RentalListing
    {
        return DB::transaction(function () use ($listing, $featured, $actor, $until, $campaign): RentalListing {
            if ($featured && $campaign !== null) {
                $campaign = Campaign::query()->lockForUpdate()->findOrFail($campaign->id);
                if ($campaign->type !== 'featured' || $campaign->status !== 'active') {
                    throw new ApiException('campaign_not_active', 'Featured placements need an active featured campaign.', 422);
                }
                if ($until === null) {
                    $until = $campaign->ends_at;
                } elseif ($campaign->ends_at !== null && $until > $campaign->ends_at) {
                    throw new ApiException('featured_until_after_campaign', 'The placement cannot outlast its campaign.', 422);
                }
            }
            $locked = RentalListing::query()->lockForUpdate()->findOrFail($listing->id);
            if ($featured && $locked->status !== RentalListingStatus::Published) {
                throw new ApiException('invalid_transition', 'Only a published listing can be featured.', 422);
            }
            $old = $this->snapshot($locked);
            $locked->forceFill($featured ? [
                'featured_at' => now(), 'featured_until' => $until,
                'featured_source' => $campaign !== null ? FeaturedSource::Campaign : FeaturedSource::Admin,
                'featured_campaign_id' => $campaign?->id,
            ] : ['featured_at' => null, 'featured_until' => null, 'featured_source' => null, 'featured_campaign_id' => null])->save();
            $this->audit->record($featured ? 'listing.featured' : 'listing.unfeatured', $locked, $old, $this->snapshot($locked), $actor);

            return $locked->refresh();
        });
    }

    /**
     * The current 30-day cycle of a subscription. Renewals extend `ends_at` by whole cycles, so the cycle that
     * contains now ends at the first cycle boundary after now.
     *
     * @return array{0: CarbonInterface, 1: CarbonInterface}
     */
    public function cycle(Subscription $subscription): array
    {
        $cycleSeconds = SubscriptionService::CYCLE_DAYS * 86400;
        $cycles = max(1, (int) ceil(max(0, now()->diffInSeconds($subscription->ends_at, false)) / $cycleSeconds));
        $start = $subscription->ends_at->copy()->subDays(SubscriptionService::CYCLE_DAYS * $cycles);
        if ($subscription->starts_at !== null && $start->lessThan($subscription->starts_at)) {
            $start = $subscription->starts_at->copy();
        }

        return [$start, $subscription->ends_at->copy()->subDays(SubscriptionService::CYCLE_DAYS * ($cycles - 1))];
    }

    /** @return array{total: int, used: int, remaining: int, cycle_started_at: ?string, cycle_ends_at: ?string} */
    private function creditsFor(?Subscription $subscription): array
    {
        if ($subscription === null || $subscription->status !== SubscriptionStatus::Active) {
            return ['total' => 0, 'used' => 0, 'remaining' => 0, 'cycle_started_at' => null, 'cycle_ends_at' => null];
        }
        [$start, $end] = $this->cycle($subscription);
        $total = (int) $subscription->plan->featured_credits;
        $used = ListingFeatureUse::query()->where('subscription_id', $subscription->id)->where('created_at', '>=', $start)->count();

        return [
            'total' => $total, 'used' => $used, 'remaining' => max(0, $total - $used),
            'cycle_started_at' => $start->toIso8601String(), 'cycle_ends_at' => $end->toIso8601String(),
        ];
    }

    /** @return array<string, mixed> */
    private function snapshot(RentalListing $listing): array
    {
        return [
            'featured_until' => $listing->featured_until?->toIso8601String(),
            'featured_source' => $listing->featured_source?->value,
            'featured_campaign_id' => $listing->featured_campaign_id,
        ];
    }
}
