<?php

namespace App\Models;

use App\Enums\PlanStatsLevel;
use App\Enums\PlanSupportLevel;
use Database\Factories\PlanFactory;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

/**
 * Advertiser plan (Stage R D92). Stored and edited by admins; never deleted, only deactivated. The default plan
 * (Free) applies to every advertiser without an open subscription.
 */
class Plan extends Model
{
    /** @use HasFactory<PlanFactory> */
    use HasFactory;

    protected $fillable = [
        'key', 'name_en', 'name_ar', 'price_amount', 'currency_code', 'listings_limit', 'featured_credits', 'priority_tier',
        'stats_level', 'support_level', 'listing_duration_days', 'is_default', 'is_active', 'sort_order',
    ];

    protected function casts(): array
    {
        return [
            'price_amount' => 'decimal:3',
            'listings_limit' => 'integer',
            'featured_credits' => 'integer',
            'priority_tier' => 'integer',
            'stats_level' => PlanStatsLevel::class,
            'support_level' => PlanSupportLevel::class,
            'listing_duration_days' => 'integer',
            'is_default' => 'boolean',
            'is_active' => 'boolean',
            'sort_order' => 'integer',
        ];
    }

    public function scopeActive(Builder $query): Builder
    {
        return $query->where('is_active', true);
    }

    public function isPaid(): bool
    {
        return (float) $this->price_amount > 0;
    }
}
