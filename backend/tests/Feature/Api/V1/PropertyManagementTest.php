<?php

use App\Enums\RecordStatus;
use App\Models\Amenity;
use App\Models\Location;
use App\Models\Property;
use App\Models\PropertyType;
use App\Models\PropertyUnit;
use Database\Seeders\RoleAndPermissionSeeder;
use Laravel\Sanctum\Sanctum;

beforeEach(function () {
    $this->seed(RoleAndPermissionSeeder::class);
    $this->landlord = userWithRole('landlord');
    Sanctum::actingAs($this->landlord);
});

function propertyPayload(array $overrides = []): array
{
    return array_merge([
        'property_type_id' => PropertyType::factory()->create()->id,
        'location_id' => Location::factory()->create()->id,
        'title' => 'Sunny building in Maadi',
        'description' => 'Quiet street, close to the metro.',
        'address_line' => '12 Road 9',
    ], $overrides);
}

test('landlord creates a property owned by themselves and ignores client-supplied ownership and status', function () {
    $other = userWithRole('landlord');
    $wifi = Amenity::factory()->create();

    $this->postJson('/api/v1/landlord/properties', propertyPayload([
        'landlord_id' => $other->id,
        'status' => 'archived',
        'amenity_ids' => [$wifi->id],
        'latitude' => 29.96, 'longitude' => 31.25,
    ]))
        ->assertCreated()
        ->assertJsonPath('data.status', 'active')
        ->assertJsonPath('data.title', 'Sunny building in Maadi')
        ->assertJsonPath('data.hide_exact_address', true)
        ->assertJsonPath('data.amenities.0.id', $wifi->id)
        ->assertJsonPath('data.units_count', 1)
        ->assertJsonPath('data.unit.name', 'Main')
        ->assertJsonPath('data.unit.rental_mode', 'whole_unit');

    $property = Property::first();
    expect($property->landlord_id)->toBe($this->landlord->id)
        ->and($property->status)->toBe(RecordStatus::Active);
});

test('property creation validates required fields, coordinates and reference data', function () {
    $this->postJson('/api/v1/landlord/properties', [])
        ->assertStatus(422)->assertJsonPath('code', 'validation_failed')
        ->assertJsonValidationErrors(['property_type_id', 'location_id', 'title', 'address_line']);

    $this->postJson('/api/v1/landlord/properties', propertyPayload(['latitude' => 95, 'longitude' => 10]))
        ->assertStatus(422)->assertJsonValidationErrors(['latitude']);
    $this->postJson('/api/v1/landlord/properties', propertyPayload(['latitude' => 10]))
        ->assertStatus(422)->assertJsonValidationErrors(['longitude']);

    $inactiveLocation = Location::factory()->inactive()->create();
    $this->postJson('/api/v1/landlord/properties', propertyPayload(['location_id' => $inactiveLocation->id]))
        ->assertStatus(422)->assertJsonValidationErrors(['location_id']);

    $inactiveType = PropertyType::factory()->inactive()->create();
    $this->postJson('/api/v1/landlord/properties', propertyPayload(['property_type_id' => $inactiveType->id]))
        ->assertStatus(422)->assertJsonValidationErrors(['property_type_id']);

    $this->postJson('/api/v1/landlord/properties', propertyPayload(['location_id' => 999999]))
        ->assertStatus(422)->assertJsonValidationErrors(['location_id']);

    $inactiveAmenity = Amenity::factory()->inactive()->create();
    $this->postJson('/api/v1/landlord/properties', propertyPayload(['amenity_ids' => [$inactiveAmenity->id]]))
        ->assertStatus(422)->assertJsonValidationErrors(['amenity_ids.0']);

    expect(Property::count())->toBe(0);
});

test('updating keeps an existing deactivated reference but rejects choosing a deactivated one', function () {
    $location = Location::factory()->create();
    $property = Property::factory()->ownedBy($this->landlord)->create(['location_id' => $location->id]);
    $location->update(['is_active' => false]);

    // unchanged location (now inactive) is fine
    $this->patchJson("/api/v1/landlord/properties/{$property->id}", ['title' => 'Renamed', 'location_id' => $location->id])
        ->assertOk()->assertJsonPath('data.title', 'Renamed');

    // switching to a different inactive location is not
    $other = Location::factory()->inactive()->create();
    $this->patchJson("/api/v1/landlord/properties/{$property->id}", ['location_id' => $other->id])
        ->assertStatus(422)->assertJsonValidationErrors(['location_id']);
});

test('landlord lists only own properties with filters, sorting and the documented pagination', function () {
    $mine = Property::factory()->ownedBy($this->landlord)->count(3)->sequence(
        ['title' => 'Charlie house'], ['title' => 'Alpha tower'], ['title' => 'Bravo villa'],
    )->create();
    Property::factory()->ownedBy($this->landlord)->archived()->create(['title' => 'Old place']);
    Property::factory()->create(['title' => 'Someone elses']);
    PropertyUnit::factory()->count(2)->create(['property_id' => $mine[0]->id]);

    $titles = fn ($url) => collect($this->getJson($url)->assertOk()->json('data'))->pluck('title')->all();

    expect($titles('/api/v1/landlord/properties?sort=title'))->toBe(['Alpha tower', 'Bravo villa', 'Charlie house', 'Old place']);
    expect($titles('/api/v1/landlord/properties?filter[status]=archived'))->toBe(['Old place']);
    expect($titles('/api/v1/landlord/properties?filter[q]=tower'))->toBe(['Alpha tower']);

    $this->getJson('/api/v1/landlord/properties?per_page=2&sort=title')
        ->assertJsonPath('meta.total', 4)->assertJsonPath('meta.last_page', 2)->assertJsonCount(2, 'data');

    $this->getJson('/api/v1/landlord/properties?sort=hacked')->assertStatus(422);
    $this->getJson('/api/v1/landlord/properties?filter[status]=weird')->assertStatus(422);

    $charlie = collect($this->getJson('/api/v1/landlord/properties')->json('data'))->firstWhere('title', 'Charlie house');
    expect($charlie['units_count'])->toBe(2);
});

test('deleting archives the property, is idempotent, and blocks edits until restored', function () {
    $property = Property::factory()->ownedBy($this->landlord)->create();

    $this->deleteJson("/api/v1/landlord/properties/{$property->id}")->assertNoContent();
    $this->deleteJson("/api/v1/landlord/properties/{$property->id}")->assertNoContent();

    expect(Property::find($property->id)->status)->toBe(RecordStatus::Archived);

    $unit = PropertyUnit::factory()->create(['property_id' => $property->id]);
    $this->patchJson("/api/v1/landlord/properties/{$property->id}", ['title' => 'Nope'])
        ->assertStatus(422)->assertJsonPath('code', 'property_archived');
    $this->patchJson("/api/v1/landlord/units/{$unit->id}", ['bedrooms' => 1])
        ->assertStatus(422)->assertJsonPath('code', 'property_archived');

    $this->postJson("/api/v1/landlord/properties/{$property->id}/restore")
        ->assertOk()->assertJsonPath('data.status', 'active');
    $this->patchJson("/api/v1/landlord/properties/{$property->id}", ['title' => 'Back'])->assertOk();
});

test('a property is created with one hidden unit whose specs are validated per category', function () {
    $this->postJson('/api/v1/landlord/properties', propertyPayload([
        'specs' => ['bedrooms' => 3, 'bathrooms' => 1.5, 'area_sqm' => 95.5, 'furnishing' => 'furnished', 'floors_count' => 2],
    ]))
        ->assertCreated()
        ->assertJsonPath('data.category', 'residential')
        ->assertJsonPath('data.unit.bedrooms', 3)
        ->assertJsonPath('data.unit.bathrooms', 1.5)
        ->assertJsonPath('data.unit.furnishing', 'furnished')
        ->assertJsonPath('data.unit.floors_count', 2);
    $this->postJson('/api/v1/landlord/properties', propertyPayload(['specs' => ['frontage_width_m' => 4]]))
        ->assertStatus(422)->assertJsonValidationErrors(['specs.frontage_width_m']);

    $shop = PropertyType::factory()->commercial()->create();
    $this->postJson('/api/v1/landlord/properties', propertyPayload(['property_type_id' => $shop->id, 'specs' => ['bedrooms' => 2, 'furnishing' => 'furnished']]))
        ->assertStatus(422)->assertJsonValidationErrors(['specs.bedrooms', 'specs.furnishing']);
    $id = $this->postJson('/api/v1/landlord/properties', propertyPayload(['property_type_id' => $shop->id, 'specs' => [
        'area_sqm' => 40, 'frontage_width_m' => 6, 'utilities' => ['electricity' => true, 'water' => true, 'bathroom' => false], 'allowed_activity' => 'Pharmacy',
    ]]))
        ->assertCreated()
        ->assertJsonPath('data.category', 'commercial')
        ->assertJsonPath('data.unit.frontage_width_m', 6)
        ->assertJsonPath('data.unit.utilities.bathroom', false)
        ->assertJsonPath('data.unit.allowed_activity', 'Pharmacy')
        ->json('data.id');

    // D110 (2): there is no units layer; a building is entered apartment by apartment.
    $this->postJson("/api/v1/landlord/properties/{$id}/units", ['name' => 'Second'])->assertStatus(405);
    expect(PropertyUnit::query()->where('property_id', $id)->count())->toBe(1);
});

test('unit validation rejects bad values and fields of the other category', function () {
    $property = Property::factory()->ownedBy($this->landlord)->create();
    $url = '/api/v1/landlord/units/'.PropertyUnit::factory()->create(['property_id' => $property->id])->id;

    $this->patchJson($url, ['bathrooms' => 1.3])->assertStatus(422)->assertJsonValidationErrors(['bathrooms']);
    $this->patchJson($url, ['bedrooms' => 99])->assertStatus(422)->assertJsonValidationErrors(['bedrooms']);
    $this->patchJson($url, ['furnishing' => 'luxury'])->assertStatus(422)->assertJsonValidationErrors(['furnishing']);
    $this->patchJson($url, ['area_sqm' => -5])->assertStatus(422)->assertJsonValidationErrors(['area_sqm']);
    $this->patchJson($url, ['allowed_activity' => 'Café'])->assertStatus(422)->assertJsonValidationErrors(['allowed_activity']);

    $shop = Property::factory()->ownedBy($this->landlord)->create(['property_type_id' => PropertyType::factory()->commercial()->create()->id]);
    $shopUnit = PropertyUnit::factory()->create(['property_id' => $shop->id]);
    $this->patchJson("/api/v1/landlord/units/{$shopUnit->id}", ['bedrooms' => 1])->assertStatus(422)->assertJsonValidationErrors(['bedrooms']);
    $this->patchJson("/api/v1/landlord/units/{$shopUnit->id}", ['allowed_activity' => 'Café'])->assertOk()->assertJsonPath('data.allowed_activity', 'Café');
});

test('unit amenities: new inactive ones are rejected, already assigned ones are kept on resubmit', function () {
    $property = Property::factory()->ownedBy($this->landlord)->create();
    $amenity = Amenity::factory()->create();
    $unit = PropertyUnit::factory()->create(['property_id' => $property->id]);
    $unit->amenities()->sync([$amenity->id]);
    $amenity->update(['is_active' => false]);

    $this->patchJson("/api/v1/landlord/units/{$unit->id}", ['amenity_ids' => [$amenity->id]])->assertOk();
    expect($unit->amenities()->count())->toBe(1);

    $fresh = Amenity::factory()->inactive()->create();
    $this->patchJson("/api/v1/landlord/units/{$unit->id}", ['amenity_ids' => [$fresh->id]])
        ->assertStatus(422)->assertJsonValidationErrors(['amenity_ids.0']);

    $this->patchJson("/api/v1/landlord/units/{$unit->id}", ['amenity_ids' => []])->assertOk();
    expect($unit->amenities()->count())->toBe(0);
});

test('the hidden unit can be updated; an archived property blocks unit edits', function () {
    $property = Property::factory()->ownedBy($this->landlord)->create();
    $unit = PropertyUnit::factory()->create(['property_id' => $property->id, 'name' => 'U1']);

    $this->putJson("/api/v1/landlord/units/{$unit->id}", ['bedrooms' => 3])->assertOk()->assertJsonPath('data.bedrooms', 3);
    // renaming to its own name is not a uniqueness clash
    $this->patchJson("/api/v1/landlord/units/{$unit->id}", ['name' => 'U1'])->assertOk();
    $this->deleteJson("/api/v1/landlord/units/{$unit->id}")->assertStatus(405);

    $property->forceFill(['status' => RecordStatus::Archived])->save();
    $this->patchJson("/api/v1/landlord/units/{$unit->id}", ['bedrooms' => 1])
        ->assertStatus(422)->assertJsonPath('code', 'property_archived');
});

test('property show returns relations and unit listing supports status filter', function () {
    $property = Property::factory()->ownedBy($this->landlord)->create();
    PropertyUnit::factory()->create(['property_id' => $property->id, 'name' => 'A']);
    PropertyUnit::factory()->archived()->create(['property_id' => $property->id, 'name' => 'B']);

    $this->getJson("/api/v1/landlord/properties/{$property->id}")
        ->assertOk()
        ->assertJsonPath('data.units_count', 2)
        ->assertJsonStructure(['data' => ['property_type' => ['id', 'key', 'name'], 'location' => ['id', 'type', 'name'], 'amenities']]);

    $this->getJson("/api/v1/landlord/properties/{$property->id}/units?filter[status]=active")
        ->assertOk()->assertJsonCount(1, 'data')->assertJsonPath('data.0.name', 'A');
});

test('writes are rate limited to 30 per minute per user', function () {
    $property = Property::factory()->ownedBy($this->landlord)->create();

    foreach (range(1, 30) as $i) {
        $this->patchJson("/api/v1/landlord/properties/{$property->id}", ['title' => "Title {$i}"])->assertOk();
    }
    $this->patchJson("/api/v1/landlord/properties/{$property->id}", ['title' => 'One too many'])->assertStatus(429);
    // reads are unaffected
    $this->getJson("/api/v1/landlord/properties/{$property->id}")->assertOk();
});
