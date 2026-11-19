<?php

namespace App\Http\Resources;

use App\Models\University;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** @mixin University */
class UniversityResource extends JsonResource
{
    /** @return array<string, mixed> */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'name' => $this->localizedName(),
            'slug' => $this->slug,
            'location' => $this->whenLoaded('location', fn () => $this->location ? new LocationResource($this->location) : null),
            'latitude' => $this->latitude !== null ? (float) $this->latitude : null,
            'longitude' => $this->longitude !== null ? (float) $this->longitude : null,
            'faculties' => FacultyResource::collection($this->whenLoaded('faculties')),
        ];
    }
}
