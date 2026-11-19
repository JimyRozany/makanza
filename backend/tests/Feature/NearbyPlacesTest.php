<?php

use App\Enums\RentalListingStatus;
use App\Models\AuditLog;
use App\Models\Location;
use App\Models\NearbyPlace;
use App\Models\Property;
use App\Models\PropertyUnit;
use App\Models\RentalListing;
use App\Models\Setting;
use App\Models\User;
use Database\Seeders\RoleAndPermissionSeeder;
use Illuminate\Support\Facades\DB;
use Laravel\Sanctum\Sanctum;

beforeEach(function () {
    $this->seed(RoleAndPermissionSeeder::class);
});

function createNearbyTestImage(Property $property, User $owner): void
{
    DB::table('property_images')->insert([
        'property_id' => $property->id,
        'uploaded_by' => $owner->id,
        'disk' => 'public',
        'path' => 'properties/'.$property->id.'/'.fake()->uuid().'.jpg',
        'mime_type' => 'image/jpeg',
        'size_bytes' => 1024,
        'width' => 1200,
        'height' => 800,
        'alt_text' => 'Home',
        'sort_order' => 0,
        'is_cover' => true,
        'created_at' => now(),
        'updated_at' => now(),
    ]);
}

test('nearby place catalog is localized, filterable, permission-gated, and deactivates instead of deleting', function () {
    Setting::query()->create(['key' => 'nearby_place.categories', 'value' => ['transit', 'education']]);
    $manager = userWithRole('content_manager');
    Sanctum::actingAs($manager);
    $location = Location::factory()->create(['name' => 'Giza']);

    $this->postJson('/api/v1/admin/nearby-places', [
        'location_id' => $location->id,
        'name' => 'Metro Station',
        'name_translations' => ['ar' => 'محطة المترو'],
        'category' => 'transit',
        'latitude' => 29.987,
        'longitude' => 31.133,
    ])->assertCreated()->assertJsonPath('data.is_active', true)->assertJsonPath('data.category', 'transit');
    $place = NearbyPlace::query()->sole();

    $this->postJson('/api/v1/admin/nearby-places', ['name' => 'Invalid', 'category' => 'other'])
        ->assertUnprocessable()->assertJsonValidationErrors('category');
    $this->getJson('/api/v1/nearby-places?filter[category]=transit', ['Accept-Language' => 'ar'])
        ->assertOk()->assertJsonCount(1, 'data')->assertJsonPath('data.0.name', 'محطة المترو');
    $this->patchJson("/api/v1/admin/nearby-places/{$place->id}", ['is_active' => false])->assertOk();
    $this->getJson('/api/v1/nearby-places?filter[location_id]='.$location->id)->assertOk()->assertJsonCount(0, 'data');
    $this->deleteJson("/api/v1/admin/nearby-places/{$place->id}")->assertStatus(405);
    expect(NearbyPlace::query()->count())->toBe(1)
        ->and(AuditLog::query()->where('auditable_type', 'nearby_place')->count())->toBe(2);

    Sanctum::actingAs(userWithRole('support_agent'));
    $this->getJson('/api/v1/admin/nearby-places')->assertForbidden();
});

test('property nearby place association is permission-gated, active-only, and appears on listing detail', function () {
    $owner = userWithRole('landlord');
    $property = Property::factory()->ownedBy($owner)->create();
    $unit = PropertyUnit::factory()->create(['property_id' => $property->id]);
    createNearbyTestImage($property, $owner);
    $listing = RentalListing::factory()->create([
        'unit_id' => $unit->id,
        'rentable_id' => $unit->id,
        'created_by' => $owner->id,
        'status' => RentalListingStatus::Published,
        'slug' => 'nearby-detail-listing',
    ]);
    $place = NearbyPlace::query()->create(['name' => 'University Gate', 'category' => 'education', 'is_active' => true]);
    $inactive = NearbyPlace::query()->create(['name' => 'Closed Station', 'category' => 'transit', 'is_active' => false]);
    $manager = userWithRole('content_manager');

    Sanctum::actingAs(userWithRole('support_agent'));
    $this->putJson("/api/v1/admin/properties/{$property->id}/nearby-places", ['nearby_places' => []])->assertForbidden();

    Sanctum::actingAs($manager);
    $this->putJson("/api/v1/admin/properties/{$property->id}/nearby-places", ['nearby_places' => [
        ['id' => $place->id, 'distance_m' => 450, 'walking_minutes' => 6],
        ['id' => $inactive->id],
    ]])->assertUnprocessable()->assertJsonValidationErrors('nearby_places');

    $this->putJson("/api/v1/admin/properties/{$property->id}/nearby-places", ['nearby_places' => [
        ['id' => $place->id, 'distance_m' => 450, 'walking_minutes' => 6],
    ]])->assertOk()->assertJsonPath('data.0.id', $place->id)->assertJsonPath('data.0.distance_m', 450);
    $this->getJson("/api/v1/admin/properties/{$property->id}/nearby-places")
        ->assertOk()->assertJsonPath('data.0.walking_minutes', 6);
    $this->getJson('/api/v1/listings/nearby-detail-listing')
        ->assertOk()->assertJsonPath('data.property.nearby_places.0.id', $place->id)
        ->assertJsonPath('data.property.nearby_places.0.distance_m', 450);

    expect(DB::table('property_nearby_places')->where('property_id', $property->id)->count())->toBe(1)
        ->and(AuditLog::query()->where('action', 'property.nearby_places_synced')->count())->toBe(1)
        ->and($listing->status)->toBe(RentalListingStatus::Published);
});
