<?php

namespace Database\Seeders;

use App\Models\Currency;
use App\Models\Plan;
use Illuminate\Database\Seeder;

/**
 * Stage R D92 plans (monthly, EGP). `firstOrCreate` by key: admin edits are never overwritten. Safe in every
 * environment; production runs it once at launch (RUNBOOK §1).
 */
class PlanSeeder extends Seeder
{
    public function run(): void
    {
        Currency::query()->firstOrCreate(['code' => 'EGP'], ['name' => 'Egyptian Pound', 'symbol' => 'E£', 'minor_unit' => 2, 'is_active' => true]);

        $plans = [
            // key, en, ar, price, listings, featured credits, priority, stats, support, listing days
            ['free', 'Free', 'مجاني', '0', 1, 0, 0, 'none', 'normal', 120],
            ['starter', 'Starter', 'البداية', '200', 4, 0, 0, 'basic', 'normal', null],
            ['growth', 'Growth', 'النمو', '350', 8, 1, 1, 'detailed', 'normal', null],
            ['professional', 'Professional', 'المحترف', '600', 15, 3, 2, 'detailed', 'normal', null],
            ['business', 'Business', 'الأعمال', '1000', 30, 7, 3, 'detailed', 'priority', null],
            ['premium', 'Premium', 'المميز', '1500', 50, 15, 4, 'advanced', 'premium', null],
        ];
        foreach ($plans as $order => [$key, $en, $ar, $price, $limit, $credits, $tier, $stats, $support, $days]) {
            Plan::query()->firstOrCreate(['key' => $key], [
                'name_en' => $en, 'name_ar' => $ar, 'price_amount' => $price, 'currency_code' => 'EGP',
                'listings_limit' => $limit, 'featured_credits' => $credits, 'priority_tier' => $tier,
                'stats_level' => $stats, 'support_level' => $support, 'listing_duration_days' => $days,
                'is_default' => $key === 'free', 'is_active' => true, 'sort_order' => $order + 1,
            ]);
        }
    }
}
