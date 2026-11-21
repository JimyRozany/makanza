<?php

use App\Enums\RecordStatus;
use App\Enums\RentalListingStatus;
use App\Enums\RentalMode;
use App\Models\Amenity;
use App\Models\Bed;
use App\Models\Location;
use App\Models\Property;
use App\Models\PropertyType;
use App\Models\PropertyUnit;
use App\Models\RentalListing;
use App\Models\Room;
use App\Models\University;
use Database\Seeders\RoleAndPermissionSeeder;

beforeEach(function () {
    $this->seed(RoleAndPermissionSeeder::class);
});
use Illuminate\Support\Facades\DB;

function addPublicListingImage(Property $property): void
{
    DB::table('property_images')->insert([
        'property_id' => $property->id,
        'uploaded_by' => $property->landlord_id,
        'disk' => 'public',
        'path' => 'properties/'.$property->id.'/'.fake()->uuid().'.jpg',
        'mime_type' => 'image/jpeg',
        'size_bytes' => 1000,
        'width' => 1200,
        'height' => 800,
        'alt_text' => 'Home',
        'sort_order' => 0,
        'is_cover' => true,
        'created_at' => now(),
        'updated_at' => now(),
    ]);
}

function publishedListing(Property $property, array $unitAttributes = [], array $listingAttributes = []): RentalListing
{
    $unit = PropertyUnit::factory()->create(['property_id' => $property->id] + $unitAttributes);

    return RentalListing::factory()->create([
        'unit_id' => $unit->id,
        'rentable_type' => 'unit',
        'rentable_id' => $unit->id,
        'created_by' => $property->landlord_id,
        'status' => RentalListingStatus::Published,
        'published_at' => now(),
    ] + $listingAttributes);
}

test('public listings include only eligible published offers and hide exact addresses', function () {
    $visibleProperty = Property::factory()->create(['hide_exact_address' => true, 'address_line' => 'Private street 9']);
    addPublicListingImage($visibleProperty);
    $visible = publishedListing($visibleProperty, ['bedrooms' => 2], ['slug' => 'visible-home']);

    $pendingProperty = Property::factory()->pending()->create();
    addPublicListingImage($pendingProperty);
    $hidden = publishedListing($pendingProperty, [], ['slug' => 'pending-property-home']);

    $this->getJson('/api/v1/listings')->assertOk()
        ->assertJsonCount(1, 'data')
        ->assertJsonPath('data.0.id', $visible->id)
        ->assertJsonPath('data.0.property.address_line', null);
    $this->getJson('/api/v1/listings/visible-home')->assertOk()
        ->assertJsonPath('data.slug', 'visible-home')
        ->assertJsonPath('data.property.hide_exact_address', true)
        ->assertJsonPath('data.property.cover_image.alt_text', 'Home');
    $this->getJson('/api/v1/properties')->assertNotFound();
    $this->getJson('/api/v1/properties/'.$visibleProperty->id)->assertNotFound();
    $this->getJson('/api/v1/listings/pending-property-home')->assertNotFound();
    expect($hidden->status)->toBe(RentalListingStatus::Published);
});

test('public listing filters and sorting operate on eligible inventory', function () {
    $studio = PropertyType::factory()->create(['key' => 'studio-filter', 'name' => 'Studio']);
    $apartment = PropertyType::factory()->create(['key' => 'apartment-filter', 'name' => 'Apartment']);
    $firstProperty = Property::factory()->create(['is_featured' => false, 'property_type_id' => $studio->id]);
    addPublicListingImage($firstProperty);
    $cheap = publishedListing($firstProperty, ['bedrooms' => 1], ['title' => 'Compact student studio', 'price_amount' => '5000.000', 'slug' => 'compact-studio']);

    $featuredProperty = Property::factory()->create(['is_featured' => true, 'property_type_id' => $apartment->id]);
    addPublicListingImage($featuredProperty);
    $premium = publishedListing($featuredProperty, ['bedrooms' => 3], ['title' => 'Large student apartment', 'price_amount' => '12000.000', 'slug' => 'large-apartment']);

    $this->getJson('/api/v1/listings?sort=featured')->assertOk()->assertJsonPath('data.0.id', $premium->id);
    $this->getJson('/api/v1/listings?sort=price_asc&filter[min_price]=6000')
        ->assertOk()->assertJsonCount(1, 'data')->assertJsonPath('data.0.id', $premium->id);
    $this->getJson('/api/v1/listings?filter[bedrooms]=2&filter[q]=Large')
        ->assertOk()->assertJsonCount(1, 'data')->assertJsonPath('data.0.id', $premium->id);
    $this->getJson('/api/v1/listings?filter[property_type_id]='.$studio->id)
        ->assertOk()->assertJsonCount(1, 'data')->assertJsonPath('data.0.id', $cheap->id);
    $this->getJson('/api/v1/listings?filter[min_price]=9000&filter[max_price]=1000')->assertUnprocessable();
});

test('public listing search filters by amenities and availability date', function () {
    $wifi = Amenity::factory()->create(['key' => 'wifi-filter']);
    $parking = Amenity::factory()->create(['key' => 'parking-filter']);
    $inactive = Amenity::factory()->inactive()->create();

    $firstProperty = Property::factory()->create();
    addPublicListingImage($firstProperty);
    $firstProperty->amenities()->attach($wifi->id);
    $first = publishedListing($firstProperty);

    $secondProperty = Property::factory()->create();
    addPublicListingImage($secondProperty);
    $secondProperty->amenities()->attach($wifi->id);
    $second = publishedListing($secondProperty, [], [
        'available_from' => '2026-12-01',
        'available_until' => '2026-12-31',
    ]);
    $second->unit->amenities()->attach($parking->id);

    $response = $this->getJson('/api/v1/listings?filter[amenity_ids][]='.$wifi->id.'&sort=newest')
        ->assertOk()->assertJsonCount(2, 'data');
    expect(collect($response->json('data'))->pluck('id')->all())->toContain($first->id, $second->id);

    $this->getJson('/api/v1/listings?filter[amenity_ids][]='.$wifi->id.'&filter[amenity_ids][]='.$parking->id)
        ->assertOk()->assertJsonCount(1, 'data')->assertJsonPath('data.0.id', $second->id);
    $this->getJson('/api/v1/listings?filter[amenity_ids][]='.$inactive->id)->assertUnprocessable();
    $this->getJson('/api/v1/listings?filter[amenity_ids][]=999999')->assertUnprocessable();

    $this->getJson('/api/v1/listings?filter[available_on]=2026-11-20')
        ->assertOk()->assertJsonCount(1, 'data')->assertJsonPath('data.0.id', $first->id);
    $this->getJson('/api/v1/listings?filter[available_on]=2026-12-15&sort=newest')
        ->assertOk()->assertJsonCount(2, 'data');
    $this->getJson('/api/v1/listings?filter[available_on]=2027-01-15')
        ->assertOk()->assertJsonCount(1, 'data')->assertJsonPath('data.0.id', $first->id);
    $this->getJson('/api/v1/listings?filter[available_on]=15-12-2026')->assertUnprocessable();
});

test('public listing details expose amenities, rentables summary and owner', function () {
    $property = Property::factory()->create();
    addPublicListingImage($property);
    $propertyAmenity = Amenity::factory()->create(['key' => 'detail-wifi', 'name' => 'Wifi']);
    $property->amenities()->attach($propertyAmenity->id);

    $unit = PropertyUnit::factory()->create(['property_id' => $property->id, 'rental_mode' => RentalMode::PerRoom]);
    Room::factory()->create(['unit_id' => $unit->id]);
    Room::factory()->create(['unit_id' => $unit->id]);
    Room::factory()->create(['unit_id' => $unit->id, 'status' => RecordStatus::Archived]);
    $room = Room::factory()->create(['unit_id' => $unit->id]);
    $unitAmenity = Amenity::factory()->create(['key' => 'detail-desk', 'name' => 'Desk']);
    $unit->amenities()->attach($unitAmenity->id);
    $listing = RentalListing::factory()->create([
        'unit_id' => $unit->id,
        'rentable_type' => 'room',
        'rentable_id' => $room->id,
        'created_by' => $property->landlord_id,
        'status' => RentalListingStatus::Published,
        'slug' => 'detail-room-home',
        'published_at' => now(),
    ]);

    $this->getJson('/api/v1/listings/detail-room-home')->assertOk()
        ->assertJsonPath('data.rentables_summary.type', 'room')
        ->assertJsonPath('data.rentables_summary.total', 3)
        ->assertJsonPath('data.rentables_summary.available', 3)
        ->assertJsonPath('data.owner.verified', false)
        ->assertJsonFragment(['key' => 'detail-wifi'])
        ->assertJsonFragment(['key' => 'detail-desk']);

    expect(collect($this->getJson('/api/v1/listings')->json('data'))->firstWhere('id', $listing->id))
        ->toMatchArray(['rentables_summary' => ['type' => 'room', 'total' => 3, 'available' => 3, 'reserved' => 0, 'occupied' => 0]]);
});

test('public listings exclude archived units, rooms and beds', function () {
    $property = Property::factory()->create();
    addPublicListingImage($property);
    $unitListing = publishedListing($property);
    $unitListing->unit->forceFill(['status' => RecordStatus::Archived])->save();

    $roomUnit = PropertyUnit::factory()->create(['property_id' => $property->id, 'rental_mode' => RentalMode::PerRoom]);
    $room = Room::factory()->create(['unit_id' => $roomUnit->id, 'status' => RecordStatus::Archived]);
    $roomListing = RentalListing::factory()->create([
        'unit_id' => $roomUnit->id, 'rentable_type' => 'room', 'rentable_id' => $room->id,
        'created_by' => $property->landlord_id, 'status' => RentalListingStatus::Published,
    ]);

    $bedUnit = PropertyUnit::factory()->create(['property_id' => $property->id, 'rental_mode' => RentalMode::PerBed]);
    $bedRoom = Room::factory()->create(['unit_id' => $bedUnit->id]);
    $bed = Bed::factory()->create(['room_id' => $bedRoom->id, 'status' => RecordStatus::Archived]);
    $bedListing = RentalListing::factory()->create([
        'unit_id' => $bedUnit->id, 'rentable_type' => 'bed', 'rentable_id' => $bed->id,
        'created_by' => $property->landlord_id, 'status' => RentalListingStatus::Published,
    ]);

    $activeRoom = Room::factory()->create(['unit_id' => $roomUnit->id, 'status' => RecordStatus::Active]);
    $activeRoomListing = RentalListing::factory()->create([
        'unit_id' => $roomUnit->id, 'rentable_type' => 'room', 'rentable_id' => $activeRoom->id,
        'created_by' => $property->landlord_id, 'status' => RentalListingStatus::Published,
    ]);
    $activeBed = Bed::factory()->create(['room_id' => $bedRoom->id, 'status' => RecordStatus::Active]);
    $activeBedListing = RentalListing::factory()->create([
        'unit_id' => $bedUnit->id, 'rentable_type' => 'bed', 'rentable_id' => $activeBed->id,
        'created_by' => $property->landlord_id, 'status' => RentalListingStatus::Published,
    ]);

    $this->getJson('/api/v1/listings')->assertOk()->assertJsonCount(2, 'data')
        ->assertJsonFragment(['type' => 'room', 'id' => $activeRoom->id, 'name' => $activeRoom->name, 'capacity' => $activeRoom->capacity])
        ->assertJsonFragment(['type' => 'bed', 'id' => $activeBed->id, 'name' => $activeBed->label, 'capacity' => 1]);
    expect([$roomListing->status, $bedListing->status])->toBe([RentalListingStatus::Published, RentalListingStatus::Published]);
});

test('university distance filter uses university coordinates and respects hidden property addresses', function () {
    $university = University::query()->create([
        'name' => 'Cairo University', 'slug' => 'distance-cairo-university', 'latitude' => '30.0000000', 'longitude' => '31.0000000',
    ]);
    $owner = userWithRole('landlord');
    $makeListing = function (string $slug, float $locationLat, float $locationLon, float $propertyLat, float $propertyLon, bool $hideAddress) use ($owner): RentalListing {
        $location = Location::factory()->create(['latitude' => $locationLat, 'longitude' => $locationLon]);
        $property = Property::factory()->ownedBy($owner)->create([
            'location_id' => $location->id,
            'latitude' => $propertyLat,
            'longitude' => $propertyLon,
            'hide_exact_address' => $hideAddress,
        ]);
        addPublicListingImage($property);
        $unit = PropertyUnit::factory()->create(['property_id' => $property->id]);

        return RentalListing::factory()->create([
            'unit_id' => $unit->id,
            'rentable_id' => $unit->id,
            'created_by' => $owner->id,
            'status' => RentalListingStatus::Published,
            'slug' => $slug,
            'published_at' => now(),
        ]);
    };

    $near = $makeListing('university-near', 30.005, 31.0, 30.005, 31.0, false);
    $hiddenNear = $makeListing('university-hidden-near', 30.01, 31.0, 32.0, 32.0, true);
    $far = $makeListing('university-far', 30.2, 31.0, 30.2, 31.0, false);
    $response = $this->getJson('/api/v1/listings?filter[university_id]='.$university->id.'&filter[max_distance_km]=2&sort=newest')
        ->assertOk()->assertJsonCount(2, 'data');
    expect(collect($response->json('data'))->pluck('id')->all())->toContain($near->id, $hiddenNear->id)->not->toContain($far->id);
    $hiddenItem = collect($response->json('data'))->firstWhere('id', $hiddenNear->id);
    expect($hiddenItem['property']['address_line'])->toBeNull()
        ->and($hiddenItem['property'])->not->toHaveKey('latitude')
        ->and($hiddenItem['property'])->not->toHaveKey('longitude');

    $this->getJson('/api/v1/listings?filter[university_id]='.$university->id)->assertUnprocessable();
    $universityWithoutCoordinates = University::query()->create(['name' => 'No Coordinates', 'slug' => 'no-coordinates']);
    $this->getJson('/api/v1/listings?filter[university_id]='.$universityWithoutCoordinates->id.'&filter[max_distance_km]=5')
        ->assertUnprocessable()->assertJsonValidationErrors('filter.university_id');
});
