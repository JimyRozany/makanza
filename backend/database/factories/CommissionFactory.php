<?php

namespace Database\Factories;

use App\Enums\CommissionStatus;
use App\Models\Commission;
use App\Models\Rental;
use Illuminate\Database\Eloquent\Factories\Factory;

/** @extends Factory<Commission> */
class CommissionFactory extends Factory
{
    public function definition(): array
    {
        return [
            'rental_id' => Rental::factory(),
            'payer_type' => 'student',
            'payer_id' => fn (array $attributes): int => (int) Rental::query()->findOrFail($attributes['rental_id'])->student_id,
            'amount' => '250.000',
            'currency_code' => fn (array $attributes): string => Rental::query()->findOrFail($attributes['rental_id'])->currency_code,
            'status' => CommissionStatus::Due,
            'calculation' => ['type' => 'fixed', 'configured_value' => '250.000', 'basis_amount' => '5000.000'],
            'due_date' => now()->addDays(7)->toDateString(),
        ];
    }
}
