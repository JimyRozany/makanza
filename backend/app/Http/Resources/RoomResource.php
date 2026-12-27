<?php

namespace App\Http\Resources;

use App\Models\Room;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class RoomResource extends JsonResource
{
    /**
     * Transform the resource into an array.
     *
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        /** @var Room $room */
        $room = $this->resource;

        return [
            'id' => $room->id,
            'unit_id' => $room->unit_id,
            'name' => $room->name,
            'capacity' => $room->capacity,
            'area_sqm' => $room->area_sqm !== null ? (float) $room->area_sqm : null,
            'furnishing' => $room->furnishing?->value,
            'description' => $room->description,
            'price_amount' => $room->price_amount,
            'status' => $room->status->value,
            'beds_count' => $this->whenCounted('beds'),
            'beds' => BedResource::collection($this->whenLoaded('beds')),
            'created_at' => $room->created_at?->toIso8601String(),
            'updated_at' => $room->updated_at?->toIso8601String(),
        ];
    }
}
