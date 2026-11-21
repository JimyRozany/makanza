<?php

namespace Database\Factories;

use App\Enums\RentalStatus;
use App\Models\Booking;
use App\Models\Rental;
use App\Models\RentalListing;
use Illuminate\Database\Eloquent\Factories\Factory;

/** @extends Factory<Rental> */
class RentalFactory extends Factory
{
    public function definition(): array
    {
        return [
            'booking_id' => Booking::factory(),
            'rental_listing_id' => fn (array $attributes): int => (int) Booking::query()->findOrFail($attributes['booking_id'])->rental_listing_id,
            'unit_id' => fn (array $attributes): int => (int) RentalListing::query()->findOrFail($attributes['rental_listing_id'])->unit_id,
            'property_id' => fn (array $attributes): int => (int) RentalListing::query()->findOrFail($attributes['rental_listing_id'])->unit->property_id,
            'rentable_type' => 'unit',
            'rentable_id' => fn (array $attributes): int => (int) RentalListing::query()->findOrFail($attributes['rental_listing_id'])->rentable_id,
            'student_id' => fn (array $attributes): int => (int) Booking::query()->findOrFail($attributes['booking_id'])->tenant_id,
            'owner_id' => fn (array $attributes): int => (int) RentalListing::query()->findOrFail($attributes['rental_listing_id'])->unit->property->landlord_id,
            'start_date' => now()->toDateString(),
            'end_date' => now()->addMonths(6)->toDateString(),
            'occupants_count' => 1,
            'price_amount' => '5000.000',
            'currency_code' => 'EGP',
            'rental_period' => 'monthly',
            'status' => RentalStatus::Upcoming,
        ];
    }
}
