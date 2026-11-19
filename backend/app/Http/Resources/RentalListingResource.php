<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class RentalListingResource extends JsonResource
{
    /**
     * Transform the resource into an array.
     *
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'created_by' => $this->created_by,
            'unit_id' => $this->unit_id,
            'rentable' => ['type' => $this->rentable_type, 'id' => $this->rentable_id],
            'title' => $this->title,
            'slug' => $this->slug,
            'description' => $this->description,
            'price' => ['amount' => $this->price_amount, 'currency' => $this->currency_code],
            'rental_period' => $this->rental_period,
            'deposit' => $this->deposit_amount === null
                ? null
                : ['amount' => $this->deposit_amount, 'currency' => $this->currency_code],
            'available_from' => $this->available_from?->toDateString(),
            'available_until' => $this->available_until?->toDateString(),
            'status' => $this->status->value,
            'submitted_at' => $this->submitted_at?->toIso8601String(),
            'published_at' => $this->published_at?->toIso8601String(),
            'reviewed_at' => $this->reviewed_at?->toIso8601String(),
            'reviewed_by' => $this->reviewed_by,
            'rejection_reason' => $this->rejection_reason,
            'created_at' => $this->created_at?->toIso8601String(),
            'updated_at' => $this->updated_at?->toIso8601String(),
        ];
    }
}
