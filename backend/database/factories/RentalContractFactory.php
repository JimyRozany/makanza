<?php

namespace Database\Factories;

use App\Models\Rental;
use App\Models\RentalContract;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/** @extends Factory<RentalContract> */
class RentalContractFactory extends Factory
{
    public function definition(): array
    {
        return [
            'rental_id' => Rental::factory(),
            'uploaded_by' => fn (array $attributes): int => (int) Rental::query()->findOrFail($attributes['rental_id'])->student_id,
            'disk' => 'private',
            'path' => 'contracts/'.fake()->uuid().'.pdf',
            'original_name' => 'contract.pdf',
            'mime_type' => 'application/pdf',
            'size_bytes' => 1024,
            'sha256' => hash('sha256', fake()->uuid()),
            'version' => 1,
            'status' => 'uploaded',
        ];
    }
}
