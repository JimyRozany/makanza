<?php

namespace Database\Factories;

use App\Enums\RentPaymentStatus;
use App\Models\Rental;
use App\Models\RentPayment;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/** @extends Factory<RentPayment> */
class RentPaymentFactory extends Factory
{
    public function definition(): array
    {
        return [
            'rental_id' => Rental::factory(),
            'student_id' => fn (array $attributes): int => (int) Rental::query()->findOrFail($attributes['rental_id'])->student_id,
            'owner_id' => fn (array $attributes): int => (int) Rental::query()->findOrFail($attributes['rental_id'])->owner_id,
            'kind' => 'rent',
            'period_start' => now()->startOfMonth()->toDateString(),
            'period_end' => now()->startOfMonth()->addMonthNoOverflow()->subDay()->toDateString(),
            'due_date' => now()->startOfMonth()->toDateString(),
            'amount' => '5000.000',
            'currency_code' => fn (array $attributes): string => Rental::query()->findOrFail($attributes['rental_id'])->currency_code,
            'status' => RentPaymentStatus::Due,
        ];
    }
}
