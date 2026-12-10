<?php

namespace App\Services\Analytics;

use App\Models\AuditLog;
use App\Models\Booking;
use App\Models\Campaign;
use App\Models\CouponRedemption;
use App\Models\Property;
use App\Models\Rental;
use App\Support\Money;

/**
 * Campaign analytics (8.5). Only what MAKANZA records: coupon redemptions and discount totals per currency (never
 * summed across currencies), bookings/rentals whose commission used one of the campaign's coupons, and — for featured
 * campaigns — bookings on the properties it featured, made inside the campaign window. Impressions/clicks are not
 * tracked (Q32).
 */
class CampaignAnalyticsService
{
    /** @return array<string, mixed> */
    public function forCampaign(Campaign $campaign): array
    {
        $redemptions = CouponRedemption::query()
            ->whereIn('coupon_id', $campaign->coupons()->select('id'))
            ->with('commission:id,rental_id')
            ->get(['id', 'coupon_id', 'commission_id', 'discount_amount', 'currency_code']);
        $byCurrency = [];
        foreach ($redemptions as $r) {
            $byCurrency[$r->currency_code] ??= ['minor' => 0, 'redemptions' => 0];
            $byCurrency[$r->currency_code]['minor'] += Money::toMinor((string) $r->discount_amount);
            $byCurrency[$r->currency_code]['redemptions']++;
        }
        ksort($byCurrency);
        $couponRentalIds = $redemptions->pluck('commission.rental_id')->filter()->unique()->values();

        $featured = ['properties' => 0, 'bookings_in_window' => 0, 'rentals_from_those_bookings' => 0];
        if ($campaign->type === 'featured') {
            $propertyIds = AuditLog::query()
                ->where('action', 'property.featured')
                ->where('auditable_type', (new Property)->getMorphClass())
                ->where('new_values->featured_campaign_id', $campaign->id)
                ->pluck('auditable_id')
                ->merge(Property::query()->where('featured_campaign_id', $campaign->id)->pluck('id'))
                ->map(fn ($id) => (int) $id)->unique()->values();
            $featured['properties'] = $propertyIds->count();
            if ($propertyIds->isNotEmpty() && $campaign->starts_at !== null) {
                $bookingIds = Booking::query()
                    ->whereHas('listing.unit', fn ($q) => $q->whereIn('property_id', $propertyIds))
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
                'redemptions' => $redemptions->count(),
                'discounts' => array_map(fn ($code, $v) => ['currency' => $code, 'amount' => Money::fromMinor($v['minor']), 'redemptions' => $v['redemptions']], array_keys($byCurrency), $byCurrency),
            ],
            'attributed' => [
                'rentals' => $couponRentalIds->count(),
                'bookings' => $couponRentalIds->isEmpty() ? 0 : Rental::query()->whereIn('id', $couponRentalIds)->distinct()->count('booking_id'),
            ],
            'featured' => $featured,
            'tracking' => ['impressions' => null, 'clicks' => null],
        ];
    }
}
