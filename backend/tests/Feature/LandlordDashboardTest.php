<?php

use App\Enums\BookingStatus;
use App\Enums\RentalListingStatus;
use App\Models\Booking;
use App\Models\Property;
use App\Models\PropertyUnit;
use App\Models\RentalListing;
use App\Models\User;
use Database\Seeders\RoleAndPermissionSeeder;
use Laravel\Sanctum\Sanctum;

beforeEach(function () {
    $this->seed(RoleAndPermissionSeeder::class);
});

/** A published whole-unit listing on a property owned by $owner, created by $creator. */
function dashboardListing(User $owner, User $creator): RentalListing
{
    $property = Property::factory()->ownedBy($owner)->create();
    $unit = PropertyUnit::factory()->create(['property_id' => $property->id]);

    return RentalListing::factory()->create([
        'unit_id' => $unit->id,
        'rentable_type' => 'unit',
        'rentable_id' => $unit->id,
        'created_by' => $creator->id,
        'status' => RentalListingStatus::Published,
        'published_at' => now(),
    ]);
}

test('landlord dashboard counts bookings on the landlord properties whoever created the listing', function () {
    $owner = userWithRole('landlord');
    $otherLandlord = userWithRole('landlord');
    $staff = staffWithPermissions(['properties.manage']);
    $tenant = userWithRole('tenant');

    $ownListing = dashboardListing($owner, $owner);
    $staffCreatedListing = dashboardListing($owner, $staff);
    $foreignListingCreatedByOwner = dashboardListing($otherLandlord, $owner);

    Booking::factory()->create(['rental_listing_id' => $ownListing->id, 'tenant_id' => $tenant->id, 'status' => BookingStatus::Pending]);
    Booking::factory()->create(['rental_listing_id' => $staffCreatedListing->id, 'tenant_id' => $tenant->id, 'status' => BookingStatus::Accepted]);
    Booking::factory()->create(['rental_listing_id' => $foreignListingCreatedByOwner->id, 'tenant_id' => $tenant->id, 'status' => BookingStatus::Pending]);

    Sanctum::actingAs($owner);
    $this->getJson('/api/v1/landlord/dashboard')
        ->assertOk()
        ->assertJsonPath('data.bookings.pending', 1)
        ->assertJsonPath('data.bookings.accepted', 1);
});
