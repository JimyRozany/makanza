<?php

namespace App\Http\Resources;

use App\Models\Bed;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class BedResource extends JsonResource
{
    /**
     * Transform the resource into an array.
     *
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        /** @var Bed $bed */
        $bed = $this->resource;

        return [
            'id' => $bed->id,
            'room_id' => $bed->room_id,
            'label' => $bed->label,
            'price_amount' => $bed->price_amount,
            'status' => $bed->status->value,
            'created_at' => $bed->created_at?->toIso8601String(),
            'updated_at' => $bed->updated_at?->toIso8601String(),
        ];
    }
}
