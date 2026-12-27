<?php

use App\Enums\RentalListingStatus;
use App\Models\Booking;
use App\Models\Campaign;
use App\Models\Coupon;
use App\Models\CouponRedemption;
use App\Models\Currency;
use App\Models\Rental;
use App\Models\RentalListing;
use App\Models\SubscriptionRequest;
use Database\Seeders\RoleAndPermissionSeeder;
use Laravel\Sanctum\Sanctum;

beforeEach(function () {
    $this->seed(RoleAndPermissionSeeder::class);
    Currency::query()->firstOrCreate(['code' => 'EGP'], ['name' => 'Egyptian Pound', 'symbol' => 'E£', 'minor_unit' => 2, 'is_active' => true]);
    Currency::query()->firstOrCreate(['code' => 'USD'], ['name' => 'US Dollar', 'symbol' => '$', 'minor_unit' => 2, 'is_active' => true]);
});

test('discount campaign analytics: redemptions and discount totals per currency, no commission attribution (D89)', function () {
    $staff = staffWithPermissions(['marketing_analytics.view']);
    $campaign = Campaign::query()->forceCreate(['name' => 'Spring', 'type' => 'discount', 'status' => 'active', 'starts_at' => now()->subDay(), 'created_by' => $staff->id]);
    $coupon = new Coupon(['code' => 'SPRING', 'discount_type' => 'percent', 'value' => '10', 'campaign_id' => $campaign->id]);
    $coupon->forceFill(['status' => 'active', 'source' => 'manual'])->save();

    // Stage R D91: discounts on approved subscription requests; a pending request does not count yet.
    foreach ([['EGP', '20.000', 1, 'approved'], ['USD', '5.000', 1, 'approved'], ['EGP', '10.000', 2, 'approved'], ['EGP', '7.000', 1, 'pending']] as [$cur, $discount, $month, $status]) {
        $request = SubscriptionRequest::factory()->create(['status' => $status]);
        CouponRedemption::query()->forceCreate([
            'coupon_id' => $coupon->id, 'user_id' => $request->user_id, 'subscription_request_id' => $request->id, 'month_number' => $month,
            'discount_amount' => $discount, 'currency_code' => $cur, 'created_at' => now(),
        ]);
    }

    Sanctum::actingAs($staff);
    $this->getJson("/api/v1/admin/marketing/campaigns/{$campaign->id}/analytics")->assertOk()
        ->assertJsonPath('data.coupons.count', 1)->assertJsonPath('data.coupons.redemptions', 2)->assertJsonPath('data.coupons.discounted_months', 3)
        ->assertJsonPath('data.coupons.discounts', [
            ['currency' => 'EGP', 'amount' => '30.000', 'redemptions' => 1, 'months' => 2],
            ['currency' => 'USD', 'amount' => '5.000', 'redemptions' => 1, 'months' => 1],
        ])
        ->assertJsonMissingPath('data.attributed')
        ->assertJsonPath('data.tracking.clicks', null);

    Sanctum::actingAs(staffWithPermissions(['campaigns.manage']));
    $this->getJson("/api/v1/admin/marketing/campaigns/{$campaign->id}/analytics")->assertForbidden();
});

test('featured campaign analytics count bookings on its featured listings inside the window, even after it ended', function () {
    $staff = staffWithPermissions(['campaigns.manage', 'listings.feature', 'marketing_analytics.view']);
    Sanctum::actingAs($staff);
    $campaign = Campaign::query()->forceCreate(['name' => 'Top homes', 'type' => 'featured', 'status' => 'active', 'starts_at' => now()->subHour(), 'ends_at' => now()->addDays(5), 'created_by' => $staff->id]);
    $listing = RentalListing::factory()->create(['status' => RentalListingStatus::Published, 'published_at' => now()]);
    $this->postJson("/api/v1/admin/listings/{$listing->id}/feature", ['campaign_id' => $campaign->id])->assertOk();

    Booking::factory()->create(['rental_listing_id' => $listing->id, 'created_at' => now()->subDays(3)]);
    $inWindow = Booking::factory()->create(['rental_listing_id' => $listing->id]);
    Rental::factory()->create(['booking_id' => $inWindow->id]);
    Booking::factory()->create();

    $this->postJson("/api/v1/admin/campaigns/{$campaign->id}/end")->assertOk();
    $this->getJson("/api/v1/admin/marketing/campaigns/{$campaign->id}/analytics")->assertOk()
        ->assertJsonPath('data.featured.listings', 1)
        ->assertJsonPath('data.featured.bookings_in_window', 1)
        ->assertJsonPath('data.featured.rentals_from_those_bookings', 1);
});
