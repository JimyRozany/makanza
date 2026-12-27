<?php

namespace App\Http\Resources;

use App\Models\RentPayment;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** @mixin RentPayment */
class RentPaymentResource extends JsonResource
{
    /** @return array<string, mixed> */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'rental_id' => $this->rental_id,
            'kind' => $this->kind,
            'period' => [
                'start' => $this->period_start?->toDateString(),
                'end' => $this->period_end?->toDateString(),
            ],
            'due_date' => $this->due_date?->toDateString(),
            'amount' => ['amount' => $this->amount, 'currency' => $this->currency_code],
            'status' => $this->status->value,
            'paid_at' => $this->paid_at?->toIso8601String(),
            'method' => $this->method,
            'reference' => $this->reference,
            'reported_at' => $this->reported_at?->toIso8601String(),
            'confirmed_at' => $this->confirmed_at?->toIso8601String(),
            'overdue_at' => $this->overdue_at?->toIso8601String(),
            'note' => $this->note,
            'created_at' => $this->created_at?->toIso8601String(),
        ];
    }
}
