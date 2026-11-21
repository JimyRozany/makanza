<?php

namespace Database\Factories;

use App\Enums\BookingStatus;
use App\Models\Booking;
use App\Models\RentalListing;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/** @extends Factory<Booking> */
class BookingFactory extends Factory
{
    public function definition(): array
    {
        return [
            'rental_listing_id' => RentalListing::factory(),
            'tenant_id' => User::factory(),
            'rentable_type' => 'unit',
            'rentable_id' => fn (array $attributes): int => (int) RentalListing::query()->findOrFail($attributes['rental_listing_id'])->unit_id,
            'status' => BookingStatus::Pending,
            'message' => fake()->sentence(),
            'occupants' => 1,
            'stay_length_periods' => 6,
            'expires_at' => now()->addDays(14),
        ];
    }
}
