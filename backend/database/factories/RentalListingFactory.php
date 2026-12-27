<?php

namespace Database\Factories;

use App\Enums\RentalListingStatus;
use App\Models\Currency;
use App\Models\PropertyUnit;
use App\Models\RentalListing;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Str;

/**
 * @extends Factory<RentalListing>
 */
class RentalListingFactory extends Factory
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
            'purpose' => 'rent',
            'audience' => 'student',
            'created_by' => User::factory(),
            'title' => fake()->sentence(4),
            'slug' => fn (array $attributes): string => Str::slug($attributes['title']).'-'.Str::lower(Str::random(8)),
            'description' => fake()->paragraph(),
            'price_amount' => '8500.000',
            'currency_code' => fn (): string => Currency::query()->firstOrCreate(
                ['code' => 'EGP'],
                ['name' => 'Egyptian Pound', 'symbol' => 'E£', 'minor_unit' => 2, 'is_active' => true],
            )->code,

            'deposit_amount' => null,
            'available_from' => null,
            'available_until' => null,
            'status' => RentalListingStatus::Draft,
        ];
    }

    /** Stage R D101: a sale offer (no audience, no rent fields). */
    public function forSale(): static
    {
        return $this->state(['purpose' => 'sale', 'audience' => null, 'price_amount' => '2500000.000']);
    }
}
