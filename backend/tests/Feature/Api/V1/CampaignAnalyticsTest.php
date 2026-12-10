<?php

use App\Models\Booking;
use App\Models\Campaign;
use App\Models\Commission;
use App\Models\Coupon;
use App\Models\Currency;
use App\Models\Rental;
use App\Models\RentalListing;
use App\Services\CouponService;
use Database\Seeders\RoleAndPermissionSeeder;
use Laravel\Sanctum\Sanctum;

beforeEach(function () {
    $this->seed(RoleAndPermissionSeeder::class);
    Currency::query()->firstOrCreate(['code' => 'EGP'], ['name' => 'Egyptian Pound', 'symbol' => 'E£', 'minor_unit' => 2, 'is_active' => true]);
    Currency::query()->firstOrCreate(['code' => 'USD'], ['name' => 'US Dollar', 'symbol' => '$', 'minor_unit' => 2, 'is_active' => true]);
});

test('discount campaign analytics: redemptions and discount totals per currency, attributed bookings/rentals', function () {
    $staff = staffWithPermissions(['marketing_analytics.view']);
    $campaign = Campaign::query()->forceCreate(['name' => 'Spring', 'type' => 'discount', 'status' => 'active', 'starts_at' => now()->subDay(), 'created_by' => $staff->id]);
    $coupon = new Coupon(['code' => 'SPRING', 'discount_type' => 'percent', 'value' => '10', 'campaign_id' => $campaign->id]);
    $coupon->forceFill(['status' => 'active', 'source' => 'manual'])->save();

    foreach (['EGP' => '200.000', 'USD' => '50.000'] as $cur => $amount) {
        $rental = Rental::factory()->create(['currency_code' => $cur]);
        $commission = Commission::factory()->create(['rental_id' => $rental->id, 'amount' => $amount]);
        app(CouponService::class)->redeem($rental->student, 'SPRING', $commission->id);
    }
    $other = Rental::factory()->create();
    app(CouponService::class)->redeem($other->student, 'SPRING', Commission::factory()->create(['rental_id' => $other->id, 'amount' => '100.000'])->id);

    Sanctum::actingAs($staff);
    $this->getJson("/api/v1/admin/marketing/campaigns/{$campaign->id}/analytics")->assertOk()
        ->assertJsonPath('data.coupons.count', 1)->assertJsonPath('data.coupons.redemptions', 3)
        ->assertJsonPath('data.coupons.discounts', [
            ['currency' => 'EGP', 'amount' => '30.000', 'redemptions' => 2],
            ['currency' => 'USD', 'amount' => '5.000', 'redemptions' => 1],
        ])
        ->assertJsonPath('data.attributed.rentals', 3)->assertJsonPath('data.attributed.bookings', 3)
        ->assertJsonPath('data.tracking.clicks', null);

    Sanctum::actingAs(staffWithPermissions(['campaigns.manage']));
    $this->getJson("/api/v1/admin/marketing/campaigns/{$campaign->id}/analytics")->assertForbidden();
});

test('featured campaign analytics count bookings on its featured properties inside the window, even after it ended', function () {
    $staff = staffWithPermissions(['campaigns.manage', 'properties.feature', 'marketing_analytics.view']);
    Sanctum::actingAs($staff);
    $campaign = Campaign::query()->forceCreate(['name' => 'Top homes', 'type' => 'featured', 'status' => 'active', 'starts_at' => now()->subHour(), 'ends_at' => now()->addDays(5), 'created_by' => $staff->id]);
    $listing = RentalListing::factory()->create();
    $propertyId = $listing->unit->property_id;
    $this->postJson("/api/v1/admin/properties/{$propertyId}/feature", ['campaign_id' => $campaign->id])->assertOk();

    Booking::factory()->create(['rental_listing_id' => $listing->id, 'created_at' => now()->subDays(3)]);
    $inWindow = Booking::factory()->create(['rental_listing_id' => $listing->id]);
    Rental::factory()->create(['booking_id' => $inWindow->id]);
    Booking::factory()->create();

    $this->postJson("/api/v1/admin/campaigns/{$campaign->id}/end")->assertOk();
    $this->getJson("/api/v1/admin/marketing/campaigns/{$campaign->id}/analytics")->assertOk()
        ->assertJsonPath('data.featured.properties', 1)
        ->assertJsonPath('data.featured.bookings_in_window', 1)
        ->assertJsonPath('data.featured.rentals_from_those_bookings', 1);
});
