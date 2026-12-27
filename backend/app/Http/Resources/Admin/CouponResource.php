<?php

namespace App\Http\Resources\Admin;

use App\Models\Coupon;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** @mixin Coupon */
class CouponResource extends JsonResource
{
    /** @return array<string, mixed> */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'code' => $this->code,
            'discount_type' => $this->discount_type,
            'value' => $this->value,
            'currency_code' => $this->currency_code,
            'target' => $this->target,
            'max_redemptions' => $this->max_redemptions,
            'per_user_limit' => $this->per_user_limit,
            'applies_months' => $this->applies_months,
            'redemptions_count' => $this->redemptions_count,
            'valid_from' => $this->valid_from?->toIso8601String(),
            'valid_until' => $this->valid_until?->toIso8601String(),
            'status' => $this->status,
            'source' => $this->source,
            'campaign' => $this->whenLoaded('campaign', fn () => $this->campaign ? ['id' => $this->campaign->id, 'name' => $this->campaign->name, 'status' => $this->campaign->status] : null),
            'issued_to' => $this->whenLoaded('issuedTo', fn () => $this->issuedTo ? ['id' => $this->issuedTo->id, 'name' => $this->issuedTo->name] : null),
            'redemptions' => $this->whenLoaded('redemptions', fn () => $this->redemptions->map(fn ($r) => [
                'id' => $r->id,
                'user' => $r->user ? ['id' => $r->user->id, 'name' => $r->user->name] : null,
                'discount' => ['amount' => $r->discount_amount, 'currency' => $r->currency_code],
                'subscription_request_id' => $r->subscription_request_id,
                'month_number' => $r->month_number,
                'created_at' => $r->created_at?->toIso8601String(),
            ])->all()),
            'created_at' => $this->created_at?->toIso8601String(),
        ];
    }
}
