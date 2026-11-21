<?php

namespace Database\Factories;

use App\Enums\AppointmentStatus;
use App\Models\RentalListing;
use App\Models\User;
use App\Models\ViewingAppointment;
use Illuminate\Database\Eloquent\Factories\Factory;

/** @extends Factory<ViewingAppointment> */
class ViewingAppointmentFactory extends Factory
{
    public function definition(): array
    {
        return [
            'rental_listing_id' => RentalListing::factory(),
            'tenant_id' => User::factory(),
            'proposed_by' => fn (array $attributes): int => (int) $attributes['tenant_id'],
            'status' => AppointmentStatus::Proposed,
            'starts_at' => now()->addDay()->startOfHour(),
            'ends_at' => now()->addDay()->startOfHour()->addHour(),
            'timezone' => 'UTC',
        ];
    }
}
