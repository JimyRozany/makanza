<?php

use App\Enums\RentalListingStatus;
use App\Models\Campaign;
use App\Models\Property;
use App\Models\PropertyUnit;
use App\Models\RentalListing;
use Database\Seeders\RoleAndPermissionSeeder;
use Illuminate\Support\Facades\DB;
use Laravel\Sanctum\Sanctum;

beforeEach(function () {
    $this->seed(RoleAndPermissionSeeder::class);
});

function campaignListing(Property $property, string $published): RentalListing
{
    DB::table('property_images')->insert([
        'property_id' => $property->id, 'uploaded_by' => $property->landlord_id, 'disk' => 'public',
        'path' => 'properties/'.$property->id.'/'.fake()->uuid().'.jpg', 'mime_type' => 'image/jpeg', 'size_bytes' => 1000,
        'width' => 1200, 'height' => 800, 'alt_text' => 'Home', 'sort_order' => 0, 'is_cover' => true, 'created_at' => now(), 'updated_at' => now(),
    ]);
    $unit = PropertyUnit::factory()->create(['property_id' => $property->id]);

    return RentalListing::factory()->create([
        'unit_id' => $unit->id, 'rentable_type' => 'unit', 'rentable_id' => $unit->id, 'created_by' => $property->landlord_id,
        'status' => RentalListingStatus::Published, 'published_at' => $published,
    ]);
}

test('campaign lifecycle: draft, scheduled, active, ended and cancelled', function () {
    Sanctum::actingAs(staffWithPermissions(['campaigns.manage']));
    $this->postJson('/api/v1/admin/campaigns', ['name' => 'X', 'type' => 'featured', 'starts_at' => '2027-01-02', 'ends_at' => '2027-01-01'])
        ->assertUnprocessable()->assertJsonValidationErrors('ends_at');
    $id = $this->postJson('/api/v1/admin/campaigns', ['name' => 'Back to school', 'type' => 'featured', 'starts_at' => now()->addDay()->toIso8601String(), 'ends_at' => now()->addDays(10)->toIso8601String()])
        ->assertCreated()->assertJsonPath('data.status', 'draft')->json('data.id');

    $this->postJson("/api/v1/admin/campaigns/{$id}/start")->assertOk()->assertJsonPath('data.status', 'scheduled');
    $this->postJson("/api/v1/admin/campaigns/{$id}/start")->assertUnprocessable()->assertJsonPath('code', 'campaign_invalid_status');
    $this->patchJson("/api/v1/admin/campaigns/{$id}", ['type' => 'discount'])->assertUnprocessable()->assertJsonPath('code', 'campaign_type_locked');

    $this->travel(2)->days();
    $this->artisan('campaigns:tick')->assertSuccessful();
    expect(Campaign::find($id)->status)->toBe('active');
    $this->travel(9)->days();
    $this->artisan('campaigns:tick')->assertSuccessful();
    expect(Campaign::find($id)->status)->toBe('ended');
    $this->patchJson("/api/v1/admin/campaigns/{$id}", ['name' => 'Y'])->assertUnprocessable()->assertJsonPath('code', 'campaign_invalid_status');

    $draft = $this->postJson('/api/v1/admin/campaigns', ['name' => 'Never', 'type' => 'announcement'])->json('data.id');
    $this->postJson("/api/v1/admin/campaigns/{$draft}/end")->assertOk()->assertJsonPath('data.status', 'cancelled');
    $this->getJson('/api/v1/admin/campaigns?filter[status]=cancelled')->assertOk()->assertJsonCount(1, 'data');
});

test('campaigns need campaigns.manage', function () {
    Sanctum::actingAs(staffWithPermissions(['properties.feature']));
    $this->getJson('/api/v1/admin/campaigns')->assertForbidden();
});

test('featured placements expire, follow their campaign, and stop ranking first when expired', function () {
    $staff = staffWithPermissions(['campaigns.manage', 'properties.feature']);
    Sanctum::actingAs($staff);
    $plain = Property::factory()->create();
    $featured = Property::factory()->create();
    $plainListing = campaignListing($plain, now()->toDateTimeString());
    $featuredListing = campaignListing($featured, now()->subDay()->toDateTimeString());

    $this->postJson("/api/v1/admin/properties/{$featured->id}/feature", ['featured_until' => now()->subMinute()->toIso8601String()])->assertUnprocessable();
    $this->postJson("/api/v1/admin/properties/{$featured->id}/feature", ['featured_until' => now()->addDays(2)->toIso8601String()])
        ->assertOk()->assertJsonPath('data.is_featured', true);
    $this->getJson('/api/v1/listings?sort=featured')->assertOk()->assertJsonPath('data.0.id', $featuredListing->id);

    $this->travel(3)->days();
    // Before the job runs, the expired placement already stops ranking first.
    $this->getJson('/api/v1/listings?sort=featured')->assertOk()->assertJsonPath('data.0.id', $plainListing->id);
    $this->artisan('campaigns:tick')->assertSuccessful();
    expect($featured->refresh()->is_featured)->toBeFalse()->and($featured->featured_until)->toBeNull();

    $draft = Campaign::query()->forceCreate(['name' => 'Draft', 'type' => 'featured', 'status' => 'draft', 'created_by' => $staff->id]);
    $this->postJson("/api/v1/admin/properties/{$featured->id}/feature", ['campaign_id' => $draft->id])->assertUnprocessable()->assertJsonPath('code', 'campaign_not_active');
    $active = Campaign::query()->forceCreate(['name' => 'Live', 'type' => 'featured', 'status' => 'active', 'starts_at' => now(), 'ends_at' => now()->addDays(5), 'created_by' => $staff->id]);
    $this->postJson("/api/v1/admin/properties/{$featured->id}/feature", ['campaign_id' => $active->id, 'featured_until' => now()->addDays(6)->toIso8601String()])
        ->assertUnprocessable()->assertJsonPath('code', 'featured_until_after_campaign');
    $this->postJson("/api/v1/admin/properties/{$featured->id}/feature", ['campaign_id' => $active->id])
        ->assertOk()->assertJsonPath('data.featured_campaign_id', $active->id);
    expect($featured->refresh()->featured_until->equalTo($active->ends_at))->toBeTrue();
    $this->getJson("/api/v1/admin/campaigns/{$active->id}")->assertJsonPath('data.featured_properties_count', 1);

    $this->postJson("/api/v1/admin/campaigns/{$active->id}/end")->assertOk()->assertJsonPath('data.status', 'ended');
    expect($featured->refresh()->is_featured)->toBeFalse()->and($featured->featured_campaign_id)->toBeNull();
});
