<?php

namespace Database\Factories;

use App\Enums\RefundStatus;
use App\Models\Refund;
use App\Models\RentPayment;
use Illuminate\Database\Eloquent\Factories\Factory;

/** @extends Factory<Refund> */
class RefundFactory extends Factory
{
    public function definition(): array
    {
        return [
            'rent_payment_id' => RentPayment::factory(),
            'requested_by' => fn (array $attributes): int => (int) RentPayment::query()->findOrFail($attributes['rent_payment_id'])->student_id,
            'amount' => '1000.000',
            'currency_code' => fn (array $attributes): string => RentPayment::query()->findOrFail($attributes['rent_payment_id'])->currency_code,
            'reason' => fake()->sentence(),
            'status' => RefundStatus::Requested,
        ];
    }
}
