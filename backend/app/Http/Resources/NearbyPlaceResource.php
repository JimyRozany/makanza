<?php

namespace App\Http\Resources;

use App\Models\NearbyPlace;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** @mixin NearbyPlace */
class NearbyPlaceResource extends JsonResource
{
    /** @return array<string, mixed> */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'name' => $this->localizedName(),
            'category' => $this->category,
            'location' => $this->whenLoaded('location', fn () => $this->location ? new LocationResource($this->location) : null),
            'address_line' => $this->address_line,
            'latitude' => $this->latitude !== null ? (float) $this->latitude : null,
            'longitude' => $this->longitude !== null ? (float) $this->longitude : null,
            'distance_m' => $this->whenPivotLoaded('property_nearby_places', fn () => $this->pivot->distance_m),
            'walking_minutes' => $this->whenPivotLoaded('property_nearby_places', fn () => $this->pivot->walking_minutes),
        ];
    }
}
