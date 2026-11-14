<?php

namespace App\Http\Resources;

use App\Models\PropertyImage;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class PropertyImageResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        /** @var PropertyImage $i */
        $i = $this->resource;

        return [
            'id' => $i->id,
            'property_id' => $i->property_id,
            'unit_id' => $i->unit_id,
            'url' => $i->url(),
            'width' => $i->width,
            'height' => $i->height,
            'mime_type' => $i->mime_type,
            'size_bytes' => $i->size_bytes,
            'alt_text' => $i->alt_text,
            'sort_order' => $i->sort_order,
            'is_cover' => $i->is_cover,
            'created_at' => $i->created_at?->toIso8601String(),
        ];
    }
}
