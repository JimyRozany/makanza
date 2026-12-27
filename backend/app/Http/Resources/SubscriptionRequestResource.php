<?php

namespace App\Http\Resources;

use App\Models\SubscriptionRequest;
use App\Support\Money;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** @mixin SubscriptionRequest Never exposes the receipt path; the receipt streams from an authorized route. */
class SubscriptionRequestResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'kind' => $this->kind->value,
            'status' => $this->status->value,
            'plan' => $this->whenLoaded('plan', fn () => new PlanResource($this->plan)),
            'amount' => ['amount' => (string) $this->amount, 'currency' => $this->currency_code],
            // Stage R D91: `amount` is what the advertiser pays; the gross is the price before the coupon.
            'gross_amount' => ['amount' => Money::fromMinor(Money::toMinor((string) $this->amount) + Money::toMinor((string) $this->discount_amount)), 'currency' => $this->currency_code],
            'discount_amount' => ['amount' => (string) $this->discount_amount, 'currency' => $this->currency_code],
            'coupon_code' => $this->whenLoaded('coupon', fn () => $this->coupon?->code),
            'payment_method' => $this->payment_method,
            'payment_reference' => $this->payment_reference,
            'receipt' => ['name' => $this->original_name, 'mime_type' => $this->mime_type, 'size_bytes' => $this->size_bytes],
            'user' => $this->whenLoaded('user', fn () => ['id' => $this->user->id, 'name' => $this->user->name, 'email' => $this->user->email, 'phone' => $this->user->phone]),
            'reviewer' => $this->whenLoaded('reviewer', fn () => $this->reviewer ? ['id' => $this->reviewer->id, 'name' => $this->reviewer->name] : null),
            'reviewed_at' => $this->reviewed_at?->toIso8601String(),
            'rejection_reason' => $this->rejection_reason,
            'subscription_id' => $this->subscription_id,
            'created_at' => $this->created_at?->toIso8601String(),
        ];
    }
}
