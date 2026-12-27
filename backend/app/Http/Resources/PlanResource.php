<?php

namespace App\Http\Resources;

use App\Models\Plan;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** @mixin Plan */
class PlanResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'key' => $this->key,
            'name' => app()->getLocale() === 'ar' ? $this->name_ar : $this->name_en,
            'name_en' => $this->name_en,
            'name_ar' => $this->name_ar,
            'price' => ['amount' => (string) $this->price_amount, 'currency' => $this->currency_code],
            'listings_limit' => $this->listings_limit,
            'featured_credits' => $this->featured_credits,
            'priority_tier' => $this->priority_tier,
            'stats_level' => $this->stats_level->value,
            'support_level' => $this->support_level->value,
            'listing_duration_days' => $this->listing_duration_days,
            'is_default' => $this->is_default,
            'is_active' => $this->is_active,
            'sort_order' => $this->sort_order,
        ];
    }
}
