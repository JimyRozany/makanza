<?php

namespace App\Http\Resources\Admin;

use App\Http\Resources\NearbyPlaceResource as PublicNearbyPlaceResource;
use Illuminate\Http\Request;

class NearbyPlaceResource extends PublicNearbyPlaceResource
{
    public function toArray(Request $request): array
    {
        return parent::toArray($request) + [
            'location_id' => $this->location_id,
            'name_translations' => $this->name_translations,
            'is_active' => $this->is_active,
            'created_at' => $this->created_at?->toIso8601String(),
            'updated_at' => $this->updated_at?->toIso8601String(),
        ];
    }
}
