<?php

namespace Database\Factories;

use App\Enums\PropertyApprovalStatus;
use App\Enums\RecordStatus;
use App\Models\Location;
use App\Models\Property;
use App\Models\PropertyType;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/** @extends Factory<Property> */
class PropertyFactory extends Factory
{
    public function definition(): array
    {
        return [
            'landlord_id' => User::factory(),
            'property_type_id' => PropertyType::factory(),
            'location_id' => Location::factory(),
            'title' => fake()->sentence(4),
            'description' => fake()->paragraph(),
            'address_line' => fake()->streetAddress(),
            'postal_code' => null,
            'latitude' => null,
            'longitude' => null,
            'hide_exact_address' => true,
            'status' => RecordStatus::Active,
            'approval_status' => PropertyApprovalStatus::Approved,
            'is_featured' => false,
        ];
    }

    public function ownedBy(User $landlord): static
    {
        return $this->state(['landlord_id' => $landlord->id]);
    }

    public function archived(): static
    {
        return $this->state(['status' => RecordStatus::Archived]);
    }

    public function pending(): static
    {
        return $this->state(['approval_status' => PropertyApprovalStatus::Pending]);
    }

    public function rejected(): static
    {
        return $this->state(['approval_status' => PropertyApprovalStatus::Rejected]);
    }
}
