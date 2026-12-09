<?php

use App\Enums\RecordStatus;
use App\Enums\RentalMode;
use App\Enums\RentalStatus;
use App\Models\Bed;
use App\Models\Property;
use App\Models\PropertyUnit;
use App\Models\Rental;
use App\Models\Room;
use Database\Seeders\RoleAndPermissionSeeder;
use Laravel\Sanctum\Sanctum;

beforeEach(function () {
    $this->seed(RoleAndPermissionSeeder::class);
    $this->landlord = userWithRole('landlord');
});

/** Occupies one place (unit, room or bed) of the given unit with a rental in the given status. */
function rentPlace(PropertyUnit $unit, string $type, int $id, RentalStatus $status): void
{
    Rental::factory()->create([
        'property_id' => $unit->property_id,
        'unit_id' => $unit->id,
        'rentable_type' => $type,
        'rentable_id' => $id,
        'status' => $status,
    ]);
}

test('an approved active property is available while it has a free place and rented when every place is taken (BE-4)', function () {
    $whole = Property::factory()->ownedBy($this->landlord)->create();
    $wholeUnit = PropertyUnit::factory()->create(['property_id' => $whole->id, 'rental_mode' => RentalMode::WholeUnit]);

    $perRoom = Property::factory()->ownedBy($this->landlord)->create();
    $roomUnit = PropertyUnit::factory()->create(['property_id' => $perRoom->id, 'rental_mode' => RentalMode::PerRoom]);
    $roomA = Room::factory()->create(['unit_id' => $roomUnit->id]);
    $roomB = Room::factory()->create(['unit_id' => $roomUnit->id]);

    $perBed = Property::factory()->ownedBy($this->landlord)->create();
    $bedUnit = PropertyUnit::factory()->create(['property_id' => $perBed->id, 'rental_mode' => RentalMode::PerBed]);
    $bedRoom = Room::factory()->create(['unit_id' => $bedUnit->id]);
    $bed = Bed::factory()->create(['room_id' => $bedRoom->id]);
    Bed::factory()->create(['room_id' => $bedRoom->id, 'status' => RecordStatus::Archived]);

    expect($whole->refresh()->display_status)->toBe('available')
        ->and($perRoom->refresh()->display_status)->toBe('available')
        ->and($perBed->refresh()->display_status)->toBe('available');

    rentPlace($wholeUnit, 'unit', $wholeUnit->id, RentalStatus::Active);
    rentPlace($roomUnit, 'room', $roomA->id, RentalStatus::Upcoming);
    rentPlace($bedUnit, 'bed', $bed->id, RentalStatus::Upcoming);

    // One room of two is still free; the only active bed is taken (the archived bed does not count).
    expect($whole->refresh()->display_status)->toBe('rented')
        ->and($perRoom->refresh()->display_status)->toBe('available')
        ->and($perBed->refresh()->display_status)->toBe('rented');

    rentPlace($roomUnit, 'room', $roomB->id, RentalStatus::Active);
    expect($perRoom->refresh()->display_status)->toBe('rented');

    // An ended or cancelled rental frees the place again.
    Rental::query()->where('rentable_type', 'unit')->where('rentable_id', $wholeUnit->id)->update(['status' => RentalStatus::Ended]);
    expect($whole->refresh()->display_status)->toBe('available');
});

test('archived, pending and rejected properties keep their display status (BE-4)', function () {
    expect(Property::factory()->archived()->create()->display_status)->toBe('inactive')
        ->and(Property::factory()->pending()->create()->display_status)->toBe('pending')
        ->and(Property::factory()->rejected()->create()->display_status)->toBe('rejected');
});

test('the admin display_status filter matches the available and rented rule (BE-4)', function () {
    $free = Property::factory()->ownedBy($this->landlord)->create();
    PropertyUnit::factory()->create(['property_id' => $free->id, 'rental_mode' => RentalMode::WholeUnit]);

    $taken = Property::factory()->ownedBy($this->landlord)->create();
    $takenUnit = PropertyUnit::factory()->create(['property_id' => $taken->id, 'rental_mode' => RentalMode::WholeUnit]);
    rentPlace($takenUnit, 'unit', $takenUnit->id, RentalStatus::Active);

    Property::factory()->pending()->create();

    Sanctum::actingAs(userWithRole('platform_owner'));

    $available = $this->getJson('/api/v1/admin/properties?filter[display_status]=available')->assertOk();
    expect(collect($available->json('data'))->pluck('id')->all())->toContain($free->id)->not->toContain($taken->id)
        ->and(collect($available->json('data'))->pluck('display_status')->unique()->all())->toBe(['available']);

    $rented = $this->getJson('/api/v1/admin/properties?filter[display_status]=rented')->assertOk();
    expect(collect($rented->json('data'))->pluck('id')->all())->toContain($taken->id)->not->toContain($free->id)
        ->and(collect($rented->json('data'))->pluck('display_status')->unique()->all())->toBe(['rented']);
});
