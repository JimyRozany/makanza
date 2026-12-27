<?php

namespace App\Http\Resources;

use App\Models\PropertyType;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** @mixin PropertyType */
class PropertyTypeResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id, 'key' => $this->key, 'name' => $this->localizedName(),
            'category' => $this->category?->value ?? 'residential',
            'allows_room_rental' => (bool) $this->allows_room_rental,
        ];
    }
}
