<?php

namespace App\Http\Resources\Admin;

use App\Http\Resources\PropertyTypeResource as PublicPropertyTypeResource;
use Illuminate\Http\Request;

/** Admin view: public fields plus management fields. */
class PropertyTypeResource extends PublicPropertyTypeResource
{
    public function toArray(Request $request): array
    {
        return parent::toArray($request) + [
            'name_translations' => $this->name_translations,
            'sort_order' => $this->sort_order,
            'is_active' => $this->is_active,
            'created_at' => $this->created_at?->toIso8601String(),
            'updated_at' => $this->updated_at?->toIso8601String(),
        ];
    }
}
