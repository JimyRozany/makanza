<?php

namespace App\Http\Resources\Admin;

use App\Models\Banner;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @mixin Banner
 */
class BannerResource extends JsonResource
{
    /** @return array<string, mixed> */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id, 'type' => $this->type, 'title' => $this->title, 'translations' => $this->translations ?? (object) [],
            'image_url' => $this->imageUrl(), 'alt_text' => $this->alt_text, 'link_url' => $this->link_url, 'placement' => $this->placement,
            'starts_at' => $this->starts_at?->toIso8601String(), 'ends_at' => $this->ends_at?->toIso8601String(),
            'sort_order' => $this->sort_order, 'is_active' => $this->is_active, 'created_at' => $this->created_at?->toIso8601String(),
        ];
    }
}
