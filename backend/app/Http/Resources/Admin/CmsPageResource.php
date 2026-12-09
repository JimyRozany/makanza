<?php

namespace App\Http\Resources\Admin;

use App\Models\CmsPage;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @mixin CmsPage
 */
class CmsPageResource extends JsonResource
{
    /** @return array<string, mixed> */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id, 'key' => $this->key, 'slug' => $this->slug, 'type' => $this->type,
            'title' => $this->title, 'body' => $this->body, 'translations' => $this->translations ?? (object) [],
            'status' => $this->status, 'seo_title' => $this->seo_title, 'seo_description' => $this->seo_description,
            'published_at' => $this->published_at?->toIso8601String(), 'updated_at' => $this->updated_at?->toIso8601String(),
        ];
    }
}
