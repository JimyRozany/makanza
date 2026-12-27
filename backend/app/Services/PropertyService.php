<?php

namespace App\Services;

use App\Enums\PropertyCategory;
use App\Enums\RecordStatus;
use App\Enums\RentalMode;
use App\Exceptions\ApiException;
use App\Models\Property;
use App\Models\PropertyType;
use App\Models\PropertyUnit;
use App\Models\RentalListing;
use App\Models\User;
use Illuminate\Support\Facades\DB;

/**
 * Stage R D101/D110 (2): a property is the asset. It owns one hidden unit (created with it) that holds the specs.
 * Shared by the landlord and admin property controllers. There is no property approval any more (D103).
 */
class PropertyService
{
    /** Spec fields per category; the other category's fields are cleared. */
    private const RESIDENTIAL_ONLY = ['bedrooms', 'furnishing', 'max_occupants', 'floors_count'];

    private const COMMERCIAL_ONLY = ['frontage_width_m', 'utilities', 'allowed_activity'];

    private const SHARED = ['bathrooms', 'area_sqm', 'floor'];

    /** @param array<string, mixed> $data validated SavePropertyRequest data */
    public function create(User $owner, array $data): Property
    {
        $amenityIds = $data['amenity_ids'] ?? [];
        $specs = $data['specs'] ?? [];
        unset($data['amenity_ids'], $data['specs'], $data['landlord_id']);

        return DB::transaction(function () use ($owner, $data, $amenityIds, $specs): Property {
            $property = new Property($data);
            $property->landlord_id = $owner->id;
            $property->status = RecordStatus::Active;
            $property->save();
            $property->amenities()->sync($amenityIds);

            $unit = new PropertyUnit(['name' => 'Main', 'rental_mode' => RentalMode::WholeUnit]);
            $unit->property_id = $property->id;
            $unit->status = RecordStatus::Active;
            $this->applySpecs($unit, $this->categoryOf($property->property_type_id), $specs);
            $unit->save();

            return $property->refresh();
        });
    }

    /** @param array<string, mixed> $data validated SavePropertyRequest data */
    public function update(Property $property, array $data): Property
    {
        $amenityIds = $data['amenity_ids'] ?? null;
        $specs = $data['specs'] ?? null;
        unset($data['amenity_ids'], $data['specs'], $data['landlord_id']);

        return DB::transaction(function () use ($property, $data, $amenityIds, $specs): Property {
            $locked = Property::query()->lockForUpdate()->findOrFail($property->id);
            $unit = $this->unitOf($locked);
            if (isset($data['property_type_id']) && (int) $data['property_type_id'] !== $locked->property_type_id) {
                $this->assertTypeChangeAllowed($locked, $unit, (int) $data['property_type_id']);
            }
            $locked->update($data);
            if ($amenityIds !== null) {
                $locked->amenities()->sync($amenityIds);
            }
            $category = $this->categoryOf($locked->property_type_id);
            $this->applySpecs($unit, $category, $specs ?? []);
            if ($category === PropertyCategory::Commercial || ! $this->allowsRoomRental($locked->property_type_id)) {
                $unit->rental_mode = RentalMode::WholeUnit;
            }
            $unit->save();

            return $locked->refresh();
        });
    }

    /** The hidden unit; created on the fly for a property made before Stage R. */
    public function unitOf(Property $property): PropertyUnit
    {
        $unit = PropertyUnit::query()->where('property_id', $property->id)->orderBy('id')->lockForUpdate()->first();
        if ($unit) {
            return $unit;
        }
        $unit = new PropertyUnit(['name' => 'Main', 'rental_mode' => RentalMode::WholeUnit]);
        $unit->property_id = $property->id;
        $unit->status = RecordStatus::Active;
        $unit->save();

        return $unit;
    }

    public function categoryOf(int $propertyTypeId): PropertyCategory
    {
        return PropertyType::query()->find($propertyTypeId)?->category ?? PropertyCategory::Residential;
    }

    public function allowsRoomRental(int $propertyTypeId): bool
    {
        return (bool) PropertyType::query()->whereKey($propertyTypeId)->value('allows_room_rental');
    }

    /** @param array<string, mixed> $specs */
    private function applySpecs(PropertyUnit $unit, PropertyCategory $category, array $specs): void
    {
        $allowed = array_merge(self::SHARED, $category === PropertyCategory::Commercial ? self::COMMERCIAL_ONLY : self::RESIDENTIAL_ONLY);
        foreach ($allowed as $field) {
            if (array_key_exists($field, $specs)) {
                $unit->{$field} = $specs[$field];
            }
        }
        foreach ($category === PropertyCategory::Commercial ? self::RESIDENTIAL_ONLY : self::COMMERCIAL_ONLY as $field) {
            $unit->{$field} = null;
        }
        $unit->bedrooms ??= 0;
        $unit->bathrooms ??= $category === PropertyCategory::Commercial ? 0 : 1;
    }

    /**
     * A property with a live offer keeps its category, and keeps room rental while a per-room/per-bed listing is open.
     */
    private function assertTypeChangeAllowed(Property $property, PropertyUnit $unit, int $newTypeId): void
    {
        $hasLiveListing = RentalListing::query()->where('unit_id', $unit->id)->nonTerminal()->exists();
        if (! $hasLiveListing) {
            return;
        }
        $categoryChanges = $this->categoryOf($property->property_type_id) !== $this->categoryOf($newTypeId);
        $losesRooms = $unit->rental_mode !== RentalMode::WholeUnit && ! $this->allowsRoomRental($newTypeId);
        if ($categoryChanges || $losesRooms) {
            throw new ApiException('conflict', 'Close or archive this property\'s listings before changing it to this type.', 409);
        }
    }
}
