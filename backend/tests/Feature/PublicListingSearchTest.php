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
        'created_by' => $property->landlord_id,
        'status' => RentalListingStatus::Published,
        'published_at' => now(),
    ] + $listingAttributes);
}

test('public listings include only eligible published offers and hide exact addresses', function () {
    $visibleProperty = Property::factory()->create(['hide_exact_address' => true, 'address_line' => 'Private street 9']);
    addPublicListingImage($visibleProperty);
    $visible = publishedListing($visibleProperty, ['bedrooms' => 2], ['slug' => 'visible-home']);

    $archivedProperty = Property::factory()->archived()->create();
    addPublicListingImage($archivedProperty);
    $hidden = publishedListing($archivedProperty, [], ['slug' => 'archived-property-home']);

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
    $this->getJson('/api/v1/listings/archived-property-home')->assertNotFound();
    expect($hidden->status)->toBe(RentalListingStatus::Published);
});

test('public listing filters and sorting operate on eligible inventory', function () {
    $studio = PropertyType::factory()->create(['key' => 'studio-filter', 'name' => 'Studio']);
    $apartment = PropertyType::factory()->create(['key' => 'apartment-filter', 'name' => 'Apartment']);
    $firstProperty = Property::factory()->create(['property_type_id' => $studio->id]);
    addPublicListingImage($firstProperty);
    $cheap = publishedListing($firstProperty, ['bedrooms' => 1], ['title' => 'Compact student studio', 'price_amount' => '5000.000', 'slug' => 'compact-studio']);

    $priorityProperty = Property::factory()->create(['property_type_id' => $apartment->id]);
    addPublicListingImage($priorityProperty);
    $premium = publishedListing($priorityProperty, ['bedrooms' => 3], ['title' => 'Large student apartment', 'price_amount' => '12000.000', 'slug' => 'large-apartment', 'priority_tier' => 3]);
    $premium->forceFill(['published_at' => now()->subWeek()])->save();

    // Stage R D95: the default order is the plan priority tier, then newest; `sort=featured` is kept as an alias.
    $this->getJson('/api/v1/listings')->assertOk()->assertJsonPath('data.0.id', $premium->id)->assertJsonPath('data.1.id', $cheap->id);
    $this->getJson('/api/v1/listings?sort=featured')->assertOk()->assertJsonPath('data.0.id', $premium->id);
    $this->getJson('/api/v1/listings?sort=newest')->assertOk()->assertJsonPath('data.0.id', $cheap->id);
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

test('public listing details expose amenities, priced places, rentables summary and owner', function () {
    $property = Property::factory()->create();
    addPublicListingImage($property);
    $propertyAmenity = Amenity::factory()->create(['key' => 'detail-wifi', 'name' => 'Wifi']);
    $property->amenities()->attach($propertyAmenity->id);

    $unit = PropertyUnit::factory()->create(['property_id' => $property->id, 'rental_mode' => RentalMode::PerRoom]);
    Room::factory()->create(['unit_id' => $unit->id, 'name' => 'Room A', 'price_amount' => '3000']);
    Room::factory()->create(['unit_id' => $unit->id, 'name' => 'Room B', 'price_amount' => '2800']);
    Room::factory()->create(['unit_id' => $unit->id, 'name' => 'Room Z', 'status' => RecordStatus::Archived, 'price_amount' => '1000']);
    Room::factory()->create(['unit_id' => $unit->id, 'name' => 'Room C']);
    $unitAmenity = Amenity::factory()->create(['key' => 'detail-desk', 'name' => 'Desk']);
    $unit->amenities()->attach($unitAmenity->id);
    $listing = RentalListing::factory()->create([
        'unit_id' => $unit->id,
        'created_by' => $property->landlord_id,
        'status' => RentalListingStatus::Published,
        'slug' => 'detail-room-home',
        'price_amount' => '2800',
        'published_at' => now(),
    ]);

    $this->getJson('/api/v1/listings/detail-room-home')->assertOk()
        ->assertJsonPath('data.purpose', 'rent')
        ->assertJsonPath('data.audience', 'student')
        ->assertJsonPath('data.rental_mode', 'per_room')
        ->assertJsonPath('data.property.category', 'residential')
        ->assertJsonPath('data.property.verified', false)
        ->assertJsonCount(3, 'data.places')
        ->assertJsonPath('data.places.0.name', 'Room A')
        ->assertJsonPath('data.places.0.price.amount', '3000.000')
        ->assertJsonPath('data.places.0.state', 'available')
        ->assertJsonPath('data.places.2.state', 'unavailable')
        ->assertJsonPath('data.rentables_summary.type', 'room')
        ->assertJsonPath('data.rentables_summary.total', 3)
        ->assertJsonPath('data.owner.verified', false)
        ->assertJsonFragment(['key' => 'detail-wifi'])
        ->assertJsonFragment(['key' => 'detail-desk']);

    expect(collect($this->getJson('/api/v1/listings')->json('data'))->firstWhere('id', $listing->id)['rentables_summary'])
        ->toMatchArray(['type' => 'room', 'total' => 3, 'available' => 3, 'reserved' => 0, 'occupied' => 0]);
});

test('public listings need a free priced place for rooms and beds and hide archived units', function () {
    $property = Property::factory()->create();
    addPublicListingImage($property);
    $unitListing = publishedListing($property);
    $unitListing->unit->forceFill(['status' => RecordStatus::Archived])->save();

    $roomProperty = Property::factory()->create();
    addPublicListingImage($roomProperty);
    $unpriced = publishedListing($roomProperty, ['rental_mode' => RentalMode::PerRoom]);
    Room::factory()->create(['unit_id' => $unpriced->unit_id]);
    Room::factory()->create(['unit_id' => $unpriced->unit_id, 'status' => RecordStatus::Archived, 'price_amount' => '2000']);

    $bedProperty = Property::factory()->create();
    addPublicListingImage($bedProperty);
    $beds = publishedListing($bedProperty, ['rental_mode' => RentalMode::PerBed]);
    $bedRoom = Room::factory()->create(['unit_id' => $beds->unit_id]);
    $activeBed = Bed::factory()->create(['room_id' => $bedRoom->id, 'price_amount' => '1500']);
    Bed::factory()->create(['room_id' => $bedRoom->id, 'status' => RecordStatus::Archived, 'price_amount' => '1200']);

    $this->getJson('/api/v1/listings')->assertOk()->assertJsonCount(1, 'data')
        ->assertJsonPath('data.0.id', $beds->id)
        ->assertJsonFragment(['type' => 'bed', 'id' => $activeBed->id, 'name' => $activeBed->label, 'room_name' => $bedRoom->name, 'capacity' => 1]);
    expect([$unitListing->status, $unpriced->status])->toBe([RentalListingStatus::Published, RentalListingStatus::Published]);
});

test('public search filters sale and rent offers by purpose, audience, category and rental mode', function () {
    $shopType = PropertyType::factory()->commercial()->create(['key' => 'shop-filter']);
    $shopProperty = Property::factory()->create(['property_type_id' => $shopType->id]);
    addPublicListingImage($shopProperty);
    $shopRent = publishedListing($shopProperty, ['bedrooms' => 0, 'frontage_width_m' => 5, 'allowed_activity' => 'Pharmacy'], ['audience' => 'commercial', 'slug' => 'shop-rent']);
    $shopSale = RentalListing::factory()->forSale()->create([
        'unit_id' => $shopRent->unit_id, 'created_by' => $shopProperty->landlord_id, 'status' => RentalListingStatus::Published,
        'slug' => 'shop-sale', 'payment_method' => 'installments', 'installment_details' => 'Over 2 years',
    ]);

    $homeProperty = Property::factory()->create();
    addPublicListingImage($homeProperty);
    $family = publishedListing($homeProperty, [], ['audience' => 'family']);

    $this->getJson('/api/v1/listings?filter[purpose]=sale')->assertOk()->assertJsonCount(1, 'data')
        ->assertJsonPath('data.0.id', $shopSale->id)
        ->assertJsonPath('data.0.payment_method', 'installments')
        ->assertJsonPath('data.0.rentables_summary', null);
    $this->getJson('/api/v1/listings?filter[category]=commercial&sort=newest')->assertOk()->assertJsonCount(2, 'data');
    $this->getJson('/api/v1/listings?filter[purpose]=rent&filter[audience]=family')->assertOk()
        ->assertJsonCount(1, 'data')->assertJsonPath('data.0.id', $family->id);
    $this->getJson('/api/v1/listings/shop-rent')->assertOk()
        ->assertJsonPath('data.property.category', 'commercial')
        ->assertJsonPath('data.property.property_type_key', 'shop-filter')
        ->assertJsonPath('data.unit.allowed_activity', 'Pharmacy')
        ->assertJsonPath('data.places', null)
        ->assertJsonPath('data.payment_method', null);
    $this->getJson('/api/v1/listings?filter[rental_mode]=per_bed')->assertOk()->assertJsonCount(0, 'data');
    $this->getJson('/api/v1/listings?filter[purpose]=lease')->assertUnprocessable();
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
