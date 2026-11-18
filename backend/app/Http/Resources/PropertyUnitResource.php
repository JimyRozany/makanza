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
            'description' => $u->description,
            'status' => $u->status->value,
            'rental_mode' => $u->rental_mode?->value ?? 'whole_unit',
            'amenities' => AmenityResource::collection($this->whenLoaded('amenities')),
            'created_at' => $u->created_at?->toIso8601String(),
            'updated_at' => $u->updated_at?->toIso8601String(),
        ];
    }
}
