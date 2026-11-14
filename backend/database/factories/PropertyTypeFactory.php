<?php

namespace Database\Factories;

use App\Models\PropertyType;
use Illuminate\Database\Eloquent\Factories\Factory;

/** @extends Factory<PropertyType> */
class PropertyTypeFactory extends Factory
{
    public function definition(): array
    {
        $word = fake()->unique()->word();

        return [
            'key' => strtolower($word).'_'.fake()->unique()->numberBetween(1, 99999),
            'name' => ucfirst($word),
            'name_translations' => null,
            'sort_order' => 0,
            'is_active' => true,
        ];
    }

    public function inactive(): static
    {
        return $this->state(['is_active' => false]);
    }
}
