<?php

namespace Database\Factories;

use App\Models\Currency;
use App\Models\Plan;
use Illuminate\Database\Eloquent\Factories\Factory;

/** @extends Factory<Plan> */
class PlanFactory extends Factory
{
    public function definition(): array
    {
        return [
            'key' => 'plan_'.fake()->unique()->lexify('????????'),
            'name_en' => 'Growth',
            'name_ar' => 'النمو',
            'price_amount' => '350.000',
            'currency_code' => fn (): string => Currency::query()->firstOrCreate(
                ['code' => 'EGP'],
                ['name' => 'Egyptian Pound', 'symbol' => 'E£', 'minor_unit' => 2, 'is_active' => true],
            )->code,
            'listings_limit' => 8,
            'featured_credits' => 1,
            'priority_tier' => 1,
            'stats_level' => 'detailed',
            'support_level' => 'normal',
            'listing_duration_days' => null,
            'is_default' => false,
            'is_active' => true,
            'sort_order' => 3,
        ];
    }

    /** The default Free plan (D92): one listing shown for 120 days. */
    public function free(): static
    {
        return $this->state([
            'key' => 'free', 'name_en' => 'Free', 'name_ar' => 'مجاني', 'price_amount' => '0.000', 'listings_limit' => 1,
            'featured_credits' => 0, 'priority_tier' => 0, 'stats_level' => 'none', 'listing_duration_days' => 120,
            'is_default' => true, 'sort_order' => 1,
        ]);
    }
}
