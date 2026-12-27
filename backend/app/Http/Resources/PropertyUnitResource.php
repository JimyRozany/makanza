<?php

namespace App\Http\Resources;

use App\Models\PropertyUnit;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class PropertyUnitResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        /** @var PropertyUnit $u */
        $u = $this->resource;

        return [
            'id' => $u->id,
            'property_id' => $u->property_id,
            'name' => $u->name,
            'bedrooms' => $u->bedrooms,
            'bathrooms' => (float) $u->bathrooms,
            'area_sqm' => $u->area_sqm !== null ? (float) $u->area_sqm : null,
            'floor' => $u->floor,
            'furnishing' => $u->furnishing?->value,
            'max_occupants' => $u->max_occupants,
            'floors_count' => $u->floors_count,
            'frontage_width_m' => $u->frontage_width_m !== null ? (float) $u->frontage_width_m : null,
            'utilities' => $u->utilities,
            'allowed_activity' => $u->allowed_activity,
            'description' => $u->description,
            'status' => $u->status->value,
            'rental_mode' => $u->rental_mode?->value ?? 'whole_unit',
            'amenities' => AmenityResource::collection($this->whenLoaded('amenities')),
            'rooms' => RoomResource::collection($this->whenLoaded('rooms')),
            'created_at' => $u->created_at?->toIso8601String(),
            'updated_at' => $u->updated_at?->toIso8601String(),
        ];
    }
}
