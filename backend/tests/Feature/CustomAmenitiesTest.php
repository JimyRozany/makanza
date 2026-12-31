<?php

use App\Enums\RentalListingStatus;
use App\Enums\RentalMode;
use App\Models\Location;
use App\Models\Property;
use App\Models\PropertyType;
use App\Models\PropertyUnit;
use App\Models\RentalListing;
use Database\Seeders\RoleAndPermissionSeeder;
use Illuminate\Support\Facades\DB;
use Laravel\Sanctum\Sanctum;

/**
 * D114: besides the catalog amenities, the owner may type up to 10 extra amenities (40 characters each). They are stored
 * on the property and shown on the public listing as written.
 */
beforeEach(function () {
    $this->seed(RoleAndPermissionSeeder::class);
    $this->owner = verifiedLandlord();
});

function customAmenityPropertyPayload(array $overrides = []): array
{
    return array_merge([
        'property_type_id' => PropertyType::factory()->create()->id,
        'location_id' => Location::factory()->create()->id,
        'title' => 'Garden flat in Beni Suef',
        'address_line' => '3 Nile Street',
    ], $overrides);
}

test('the owner saves extra amenities, drops blank ones, replaces and clears them', function () {
    Sanctum::actingAs($this->owner);
    $id = $this->postJson('/api/v1/landlord/properties', customAmenityPropertyPayload([
        'custom_amenities' => ['غسالة أطباق', '  ', 'Roof garden'],
    ]))->assertCreated()
        ->assertJsonPath('data.custom_amenities', ['غسالة أطباق', 'Roof garden'])
        ->json('data.id');

    $this->patchJson("/api/v1/landlord/properties/{$id}", ['custom_amenities' => ['Solar water heater']])
        ->assertOk()->assertJsonPath('data.custom_amenities', ['Solar water heater']);
    $this->patchJson("/api/v1/landlord/properties/{$id}", ['title' => 'Garden flat, renamed'])
        ->assertOk()->assertJsonPath('data.custom_amenities', ['Solar water heater']);
    $this->patchJson("/api/v1/landlord/properties/{$id}", ['custom_amenities' => null])
        ->assertOk()->assertJsonPath('data.custom_amenities', []);
});

test('extra amenities are limited in number and length and must not repeat', function () {
    Sanctum::actingAs($this->owner);
    $this->postJson('/api/v1/landlord/properties', customAmenityPropertyPayload([
        'custom_amenities' => array_map(fn ($i) => "Extra {$i}", range(1, 11)),
    ]))->assertUnprocessable()->assertJsonValidationErrors(['custom_amenities']);

    $this->postJson('/api/v1/landlord/properties', customAmenityPropertyPayload([
        'custom_amenities' => [str_repeat('x', 41), 'Pool', 'pool'],
    ]))->assertUnprocessable()->assertJsonValidationErrors(['custom_amenities.0', 'custom_amenities.2']);
});

test('the public listing shows the extra amenities of its property', function () {
    $property = Property::factory()->ownedBy($this->owner)->create(['custom_amenities' => ['Private garage']]);
    $unit = PropertyUnit::factory()->create(['property_id' => $property->id, 'rental_mode' => RentalMode::WholeUnit]);
    $listing = RentalListing::factory()->create([
        'unit_id' => $unit->id, 'created_by' => $this->owner->id, 'status' => RentalListingStatus::Published, 'published_at' => now(),
    ]);
    DB::table('property_images')->insert([
        'property_id' => $property->id, 'unit_id' => null, 'uploaded_by' => $this->owner->id,
        'disk' => 'public', 'path' => 'properties/'.$property->id.'/cover.jpg', 'original_name' => 'cover.jpg',
        'mime_type' => 'image/jpeg', 'size_bytes' => 1024, 'width' => 1200, 'height' => 800, 'alt_text' => 'Cover',
        'sort_order' => 0, 'is_cover' => true, 'created_at' => now(), 'updated_at' => now(),
    ]);

    $this->getJson("/api/v1/listings/{$listing->slug}")->assertOk()
        ->assertJsonPath('data.property.custom_amenities', ['Private garage']);
});
