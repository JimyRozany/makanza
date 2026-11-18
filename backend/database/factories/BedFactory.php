<?php

namespace Database\Factories;

use App\Enums\RecordStatus;
use App\Models\Bed;
use App\Models\Room;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Bed>
 */
class BedFactory extends Factory
{
    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'room_id' => Room::factory(),
            'label' => 'Bed '.fake()->unique()->numberBetween(1, 99999),
            'status' => RecordStatus::Active,
        ];
    }
}
