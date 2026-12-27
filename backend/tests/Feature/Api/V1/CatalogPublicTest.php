<?php

use App\Enums\LocationType;
use App\Models\Amenity;
use App\Models\Location;
use App\Models\PropertyType;
use Database\Seeders\ReferenceDataSeeder;

test('guests can list active property types in display order', function () {
    PropertyType::factory()->create(['key' => 'b_type', 'name' => 'Bravo', 'sort_order' => 20]);
    PropertyType::factory()->create(['key' => 'a_type', 'name' => 'Alpha', 'sort_order' => 10]);
    PropertyType::factory()->inactive()->create(['key' => 'hidden', 'name' => 'Hidden']);

    $this->getJson('/api/v1/property-types')
        ->assertOk()
        ->assertJsonPath('data.0.key', 'a_type')
        ->assertJsonPath('data.1.key', 'b_type')
        ->assertJsonCount(2, 'data')
        ->assertJsonMissingPath('data.0.is_active')
        ->assertJsonMissingPath('data.0.name_translations');
});

test('names are localized from Accept-Language with fallback to the default name', function () {
    PropertyType::factory()->create(['key' => 'villa', 'name' => 'Villa', 'name_translations' => ['ar' => 'فيلا'], 'sort_order' => 1]);
    PropertyType::factory()->create(['key' => 'loft', 'name' => 'Loft', 'name_translations' => null, 'sort_order' => 2]);

    $this->getJson('/api/v1/property-types', ['Accept-Language' => 'ar'])
        ->assertOk()
        ->assertJsonPath('data.0.name', 'فيلا')
        ->assertJsonPath('data.1.name', 'Loft');

    $this->getJson('/api/v1/property-types', ['Accept-Language' => 'fr'])
        ->assertJsonPath('data.0.name', 'Villa');
});

test('seeded reference data exposes only active amenities and currencies', function () {
    $this->seed(ReferenceDataSeeder::class);
    Amenity::where('key', 'wifi')->update(['is_active' => false]);

    $this->getJson('/api/v1/property-types', ['Accept-Language' => 'ar'])
        ->assertOk()
        ->assertJsonCount(4, 'data')
        ->assertJsonPath('data.0.key', 'apartment')
        ->assertJsonPath('data.0.name', 'شقة')
        ->assertJsonPath('data.0.category', 'residential')
        ->assertJsonPath('data.0.allows_room_rental', true)
        ->assertJsonPath('data.2.key', 'villa')
        ->assertJsonPath('data.3.key', 'shop')
        ->assertJsonPath('data.3.category', 'commercial')
        ->assertJsonPath('data.3.allows_room_rental', false);

    $amenities = $this->getJson('/api/v1/amenities')->assertOk()->json('data');
    expect(collect($amenities)->pluck('key'))->not->toContain('wifi')->toContain('parking');

    $this->getJson('/api/v1/currencies')
        ->assertOk()
        ->assertJsonCount(1, 'data')
        ->assertJsonPath('data.0.code', 'EGP')
        ->assertJsonPath('data.0.minor_unit', 2);
});

test('locations can be filtered by type, parent, root and name', function () {
    $egypt = Location::factory()->create(['name' => 'Egypt', 'slug' => 'egypt']);
    $cairo = Location::factory()->ofType(LocationType::City, $egypt)->create(['name' => 'Cairo', 'slug' => 'cairo']);
    Location::factory()->ofType(LocationType::District, $cairo)->create(['name' => 'Maadi', 'slug' => 'maadi']);
    Location::factory()->ofType(LocationType::District, $cairo)->inactive()->create(['name' => 'Hidden', 'slug' => 'hidden']);

    $names = fn ($url) => collect($this->getJson($url)->assertOk()->json('data'))->pluck('name')->all();

    expect($names('/api/v1/locations?filter[type]=district'))->toBe(['Maadi']);
    expect($names('/api/v1/locations?filter[parent_id]=root'))->toBe(['Egypt']);
    expect($names("/api/v1/locations?filter[parent_id]={$cairo->id}"))->toBe(['Maadi']);
    expect($names('/api/v1/locations?filter[q]=cai'))->toBe(['Cairo']);
});

test('invalid location filters return a validation error', function () {
    $this->getJson('/api/v1/locations?filter[type]=planet')
        ->assertStatus(422)
        ->assertJsonPath('code', 'validation_failed')
        ->assertJsonValidationErrors(['filter.type']);

    $this->getJson('/api/v1/locations?filter[parent_id]=abc')->assertStatus(422);
});

test('location detail includes the ancestor path and hides inactive or unknown locations', function () {
    $egypt = Location::factory()->create(['name' => 'Egypt', 'slug' => 'egypt']);
    $cairo = Location::factory()->ofType(LocationType::City, $egypt)->create(['name' => 'Cairo', 'slug' => 'cairo']);
    $maadi = Location::factory()->ofType(LocationType::District, $cairo)->create([
        'name' => 'Maadi', 'slug' => 'maadi', 'latitude' => '29.9602000', 'longitude' => '31.2569000',
    ]);
    $off = Location::factory()->inactive()->create();

    $this->getJson("/api/v1/locations/{$maadi->id}")
        ->assertOk()
        ->assertJsonPath('data.name', 'Maadi')
        ->assertJsonPath('data.latitude', 29.9602)
        ->assertJsonPath('data.path.0.name', 'Egypt')
        ->assertJsonPath('data.path.1.name', 'Cairo')
        ->assertJsonPath('data.path.2.name', 'Maadi');

    $this->getJson("/api/v1/locations/{$off->id}")->assertNotFound()->assertJsonPath('code', 'not_found');
    $this->getJson('/api/v1/locations/999999')->assertNotFound();
});

test('lists use the documented pagination shape and cap per_page', function () {
    Location::factory()->count(3)->create();

    $this->getJson('/api/v1/locations?per_page=2')
        ->assertOk()
        ->assertJsonCount(2, 'data')
        ->assertJsonPath('meta.current_page', 1)
        ->assertJsonPath('meta.per_page', 2)
        ->assertJsonPath('meta.total', 3)
        ->assertJsonPath('meta.last_page', 2)
        ->assertJsonStructure(['data', 'meta' => ['current_page', 'per_page', 'total', 'last_page'], 'links' => ['next', 'prev']]);

    $this->getJson('/api/v1/locations?per_page=100000')->assertJsonPath('meta.per_page', 200);
});
