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
            'category' => 'residential',
            'allows_room_rental' => true,
            'sort_order' => 0,
            'is_active' => true,
        ];
    }

    public function inactive(): static
    {
        return $this->state(['is_active' => false]);
    }

    /** Stage R D101: a commercial type (e.g. shop): no rooms, rent for commercial use only. */
    public function commercial(): static
    {
        return $this->state(['category' => 'commercial', 'allows_room_rental' => false]);
    }
}
