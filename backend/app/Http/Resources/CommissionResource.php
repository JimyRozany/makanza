<?php

namespace App\Http\Resources;

use App\Models\Commission;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** @mixin Commission */
class CommissionResource extends JsonResource
{
    /** @return array<string, mixed> */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'rental_id' => $this->rental_id,
            'payer_type' => $this->payer_type,
            'payer_id' => $this->payer_id,
            'amount' => ['amount' => $this->amount, 'currency' => $this->currency_code],
            'status' => $this->status->value,
            'calculation' => $this->calculation,
            'discount' => ['amount' => $this->discount_amount ?? '0.000', 'currency' => $this->currency_code],
            'coupon_code' => $this->coupon_id ? $this->coupon?->code : null,
            'due_date' => $this->due_date?->toDateString(),
            'collected_at' => $this->collected_at?->toIso8601String(),
            'collection_note' => $this->collection_note,
            'waived_at' => $this->waived_at?->toIso8601String(),
            'waive_reason' => $this->waive_reason,
            'created_at' => $this->created_at?->toIso8601String(),
        ];
    }
}
