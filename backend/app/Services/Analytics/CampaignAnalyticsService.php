<?php

namespace App\Services\Analytics;

use App\Models\AuditLog;
use App\Models\Booking;
use App\Models\Campaign;
use App\Models\CouponRedemption;
use App\Models\Rental;
use App\Models\RentalListing;
use App\Support\Money;

/**
 * Campaign analytics (8.5). Only what MAKANZA records: coupon redemptions and discount totals per currency (never
 * summed across currencies) and — for featured
 * campaigns — bookings on the listings it featured, made inside the campaign window. Impressions/clicks are not
 * tracked (Q32).
 */
class CampaignAnalyticsService
{
    /** @return array<string, mixed> */
    public function forCampaign(Campaign $campaign): array
    {
        // Stage R D91: discounts given on approved subscription requests; `redemptions` counts runs (month 1).
        $redemptions = CouponRedemption::query()
            ->whereIn('coupon_id', $campaign->coupons()->select('id'))
            ->whereHas('subscriptionRequest', fn ($q) => $q->where('status', 'approved'))
            ->get(['id', 'coupon_id', 'discount_amount', 'currency_code', 'month_number']);
        $byCurrency = [];
        foreach ($redemptions as $r) {
            $byCurrency[$r->currency_code] ??= ['minor' => 0, 'redemptions' => 0, 'months' => 0];
            $byCurrency[$r->currency_code]['minor'] += Money::toMinor((string) $r->discount_amount);
            $byCurrency[$r->currency_code]['months']++;
            if ((int) $r->month_number === 1) {
                $byCurrency[$r->currency_code]['redemptions']++;
            }
        }
        ksort($byCurrency);

        // Stage R D94: placements are on listings.
        $featured = ['listings' => 0, 'bookings_in_window' => 0, 'rentals_from_those_bookings' => 0];
        if ($campaign->type === 'featured') {
            $listingIds = AuditLog::query()
                ->where('action', 'listing.featured')
                ->where('auditable_type', (new RentalListing)->getMorphClass())
                ->where('new_values->featured_campaign_id', $campaign->id)
                ->pluck('auditable_id')
                ->merge(RentalListing::query()->where('featured_campaign_id', $campaign->id)->pluck('id'))
                ->map(fn ($id) => (int) $id)->unique()->values();
            $featured['listings'] = $listingIds->count();
            if ($listingIds->isNotEmpty() && $campaign->starts_at !== null) {
                $bookingIds = Booking::query()
                    ->whereIn('rental_listing_id', $listingIds)
                    ->where('created_at', '>=', $campaign->starts_at)
                    ->where('created_at', '<=', $campaign->ends_at !== null && $campaign->ends_at->isPast() ? $campaign->ends_at : now())
                    ->pluck('id');
                $featured['bookings_in_window'] = $bookingIds->count();
                $featured['rentals_from_those_bookings'] = $bookingIds->isEmpty() ? 0 : Rental::query()->whereIn('booking_id', $bookingIds)->count();
            }
        }

        return [
            'campaign' => [
                'id' => $campaign->id, 'name' => $campaign->name, 'type' => $campaign->type, 'status' => $campaign->status,
                'starts_at' => $campaign->starts_at?->toIso8601String(), 'ends_at' => $campaign->ends_at?->toIso8601String(),
            ],
            'coupons' => [
                'count' => $campaign->coupons()->count(),
                'redemptions' => $redemptions->where('month_number', 1)->count(),
                'discounted_months' => $redemptions->count(),
                'discounts' => array_map(fn ($code, $v) => ['currency' => $code, 'amount' => Money::fromMinor($v['minor']), 'redemptions' => $v['redemptions'], 'months' => $v['months']], array_keys($byCurrency), $byCurrency),
            ],
            'featured' => $featured,
            'tracking' => ['impressions' => null, 'clicks' => null],
        ];
    }
}
