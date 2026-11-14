<?php

namespace Database\Factories;

use App\Enums\RecordStatus;
use App\Models\Property;
use App\Models\PropertyUnit;
use Illuminate\Database\Eloquent\Factories\Factory;

/** @extends Factory<PropertyUnit> */
class PropertyUnitFactory extends Factory
{
    public function definition(): array
    {
        return [
            'property_id' => Property::factory(),
            'name' => 'Unit '.fake()->unique()->numberBetween(1, 99999),
            'bedrooms' => fake()->numberBetween(0, 4),
            'bathrooms' => 1.0,
            'area_sqm' => fake()->randomFloat(2, 25, 250),
            'floor' => fake()->numberBetween(0, 12),
            'furnishing' => null,
            'max_occupants' => null,
            'description' => null,
            'status' => RecordStatus::Active,
        ];
    }

    public function archived(): static
    {
        return $this->state(['status' => RecordStatus::Archived]);
    }
}
