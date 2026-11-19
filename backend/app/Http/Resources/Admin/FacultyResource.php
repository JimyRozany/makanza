<?php

namespace App\Http\Resources\Admin;

use App\Http\Resources\FacultyResource as PublicFacultyResource;
use Illuminate\Http\Request;

class FacultyResource extends PublicFacultyResource
{
    public function toArray(Request $request): array
    {
        return parent::toArray($request) + [
            'name_translations' => $this->name_translations,
            'is_active' => $this->is_active,
            'created_at' => $this->created_at?->toIso8601String(),
            'updated_at' => $this->updated_at?->toIso8601String(),
        ];
    }
}
