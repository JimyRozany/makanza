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
        ->assertJsonPath('data.units_count', 0);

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

    $this->patchJson("/api/v1/landlord/properties/{$property->id}", ['title' => 'Nope'])
        ->assertStatus(422)->assertJsonPath('code', 'property_archived');
    $this->postJson("/api/v1/landlord/properties/{$property->id}/units", ['name' => 'A1'])
        ->assertStatus(422)->assertJsonPath('code', 'property_archived');

    $this->postJson("/api/v1/landlord/properties/{$property->id}/restore")
        ->assertOk()->assertJsonPath('data.status', 'active');
    $this->patchJson("/api/v1/landlord/properties/{$property->id}", ['title' => 'Back'])->assertOk();
});

test('landlord creates units with amenities and unit names are unique per property', function () {
    $property = Property::factory()->ownedBy($this->landlord)->create();
    $otherProperty = Property::factory()->ownedBy($this->landlord)->create();
    $ac = Amenity::factory()->create();

    $this->postJson("/api/v1/landlord/properties/{$property->id}/units", [
        'name' => 'Apt 3B', 'bedrooms' => 2, 'bathrooms' => 1.5, 'area_sqm' => 95.5,
        'furnishing' => 'furnished', 'amenity_ids' => [$ac->id],
        'property_id' => $otherProperty->id, 'status' => 'archived',
    ])
        ->assertCreated()
        ->assertJsonPath('data.name', 'Apt 3B')
        ->assertJsonPath('data.bathrooms', 1.5)
        ->assertJsonPath('data.furnishing', 'furnished')
        ->assertJsonPath('data.status', 'active')
        ->assertJsonPath('data.amenities.0.id', $ac->id);

    $this->postJson("/api/v1/landlord/properties/{$otherProperty->id}/units", ['name' => 'Defaults'])
        ->assertCreated()->assertJsonPath('data.bedrooms', 0)->assertJsonPath('data.bathrooms', 1);

    expect(PropertyUnit::first()->property_id)->toBe($property->id);

    $this->postJson("/api/v1/landlord/properties/{$property->id}/units", ['name' => 'Apt 3B'])
        ->assertStatus(422)->assertJsonValidationErrors(['name']);
    // same name under another property is fine
    $this->postJson("/api/v1/landlord/properties/{$otherProperty->id}/units", ['name' => 'Apt 3B'])->assertCreated();

    // archived units still reserve their name (mirrors the DB unique index)
    PropertyUnit::first()->forceFill(['status' => RecordStatus::Archived])->save();
    expect(PropertyUnit::first()->status)->toBe(RecordStatus::Archived);
    $this->postJson("/api/v1/landlord/properties/{$property->id}/units", ['name' => 'Apt 3B'])->assertStatus(422);
});

test('unit validation rejects bad values', function () {
    $property = Property::factory()->ownedBy($this->landlord)->create();
    $url = "/api/v1/landlord/properties/{$property->id}/units";

    $this->postJson($url, [])->assertStatus(422)->assertJsonValidationErrors(['name']);
    $this->postJson($url, ['name' => 'X', 'bathrooms' => 1.3])->assertStatus(422)->assertJsonValidationErrors(['bathrooms']);
    $this->postJson($url, ['name' => 'X', 'bedrooms' => 99])->assertStatus(422)->assertJsonValidationErrors(['bedrooms']);
    $this->postJson($url, ['name' => 'X', 'furnishing' => 'luxury'])->assertStatus(422)->assertJsonValidationErrors(['furnishing']);
    $this->postJson($url, ['name' => 'X', 'area_sqm' => -5])->assertStatus(422)->assertJsonValidationErrors(['area_sqm']);
    expect(PropertyUnit::count())->toBe(0);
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

test('units can be updated, archived and restored; an archived property blocks unit restore', function () {
    $property = Property::factory()->ownedBy($this->landlord)->create();
    $unit = PropertyUnit::factory()->create(['property_id' => $property->id, 'name' => 'U1']);

    $this->putJson("/api/v1/landlord/units/{$unit->id}", ['bedrooms' => 3])->assertOk()->assertJsonPath('data.bedrooms', 3);
    // renaming to its own name is not a uniqueness clash
    $this->patchJson("/api/v1/landlord/units/{$unit->id}", ['name' => 'U1'])->assertOk();

    $this->deleteJson("/api/v1/landlord/units/{$unit->id}")->assertNoContent();
    expect($unit->fresh()->status)->toBe(RecordStatus::Archived);
    $this->patchJson("/api/v1/landlord/units/{$unit->id}", ['bedrooms' => 1])
        ->assertStatus(422)->assertJsonPath('code', 'unit_archived');

    $property->forceFill(['status' => RecordStatus::Archived])->save();
    $this->postJson("/api/v1/landlord/units/{$unit->id}/restore")
        ->assertStatus(422)->assertJsonPath('code', 'property_archived');

    $property->forceFill(['status' => RecordStatus::Active])->save();
    $this->postJson("/api/v1/landlord/units/{$unit->id}/restore")->assertOk()->assertJsonPath('data.status', 'active');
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
