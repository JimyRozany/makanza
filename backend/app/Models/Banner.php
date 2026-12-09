<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Storage;

/**
 * Banner or promo (8.1, #40). The image is re-encoded by ImageProcessor; path and disk are server-generated.
 */
class Banner extends Model
{
    protected $fillable = ['type', 'title', 'translations', 'alt_text', 'link_url', 'placement', 'starts_at', 'ends_at', 'sort_order', 'is_active'];

    protected function casts(): array
    {
        return ['translations' => 'array', 'is_active' => 'boolean', 'sort_order' => 'integer', 'starts_at' => 'datetime', 'ends_at' => 'datetime'];
    }

    /** @param  Builder<Banner>  $query */
    public function scopeLive(Builder $query): void
    {
        $now = now();
        $query->where('is_active', true)
            ->where(fn ($q) => $q->whereNull('starts_at')->orWhere('starts_at', '<=', $now))
            ->where(fn ($q) => $q->whereNull('ends_at')->orWhere('ends_at', '>', $now));
    }

    public function imageUrl(): string
    {
        return Storage::disk($this->image_disk)->url($this->image_path);
    }

    /** @return array{title: string, alt_text: string|null} */
    public function localized(?string $locale = null): array
    {
        $t = $this->translations[$locale ?? app()->getLocale()] ?? [];

        return ['title' => ($t['title'] ?? null) ?: $this->title, 'alt_text' => ($t['alt_text'] ?? null) ?: $this->alt_text];
    }
}
