<?php

namespace Database\Factories;

use App\Models\Amenity;
use Illuminate\Database\Eloquent\Factories\Factory;

/** @extends Factory<Amenity> */
class AmenityFactory extends Factory
{
    public function definition(): array
    {
        $word = fake()->unique()->word();

        return [
            'key' => strtolower($word).'_'.fake()->unique()->numberBetween(1, 99999),
            'name' => ucfirst($word),
            'name_translations' => null,
            'icon' => null,
            'category' => null,
            'sort_order' => 0,
            'is_active' => true,
        ];
    }

    public function inactive(): static
    {
        return $this->state(['is_active' => false]);
    }
}
