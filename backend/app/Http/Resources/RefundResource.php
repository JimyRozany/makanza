<?php

namespace App\Http\Resources;

use App\Models\Refund;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** @mixin Refund */
class RefundResource extends JsonResource
{
    /** @return array<string, mixed> */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'rent_payment_id' => $this->rent_payment_id,
            'amount' => ['amount' => $this->amount, 'currency' => $this->currency_code],
            'reason' => $this->reason,
            'status' => $this->status->value,
            'decision_note' => $this->decision_note,
            'decided_at' => $this->decided_at?->toIso8601String(),
            'processed_at' => $this->processed_at?->toIso8601String(),
            'processing_reference' => $this->processing_reference,
            'created_at' => $this->created_at?->toIso8601String(),
        ];
    }
}
