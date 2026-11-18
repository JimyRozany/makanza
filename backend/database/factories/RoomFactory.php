<?php

namespace Database\Factories;

use App\Enums\RecordStatus;
use App\Models\PropertyUnit;
use App\Models\Room;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Room>
 */
class RoomFactory extends Factory
{
    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'unit_id' => PropertyUnit::factory(),
            'name' => 'Room '.fake()->unique()->numberBetween(1, 99999),
            'capacity' => 1,
            'area_sqm' => null,
            'furnishing' => null,
            'description' => null,
            'status' => RecordStatus::Active,
        ];
    }
}
