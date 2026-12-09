<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Str;

/**
 * CMS page (8.1, #40). System pages (`about`, `contact`, `privacy`, `terms`) cannot be deleted.
 * Body is Markdown; it is rendered to safe HTML on the server (D84, raw HTML escaped).
 */
class CmsPage extends Model
{
    public const SYSTEM_KEYS = ['about', 'contact', 'privacy', 'terms'];

    protected $fillable = ['key', 'slug', 'type', 'title', 'body', 'translations', 'status', 'seo_title', 'seo_description'];

    protected function casts(): array
    {
        return ['translations' => 'array', 'published_at' => 'datetime'];
    }

    /** @return array{title: string, body: string|null} */
    public function localized(?string $locale = null): array
    {
        $locale ??= app()->getLocale();
        $t = $this->translations[$locale] ?? [];

        return ['title' => ($t['title'] ?? null) ?: $this->title, 'body' => ($t['body'] ?? null) ?: $this->body];
    }

    public static function renderMarkdown(?string $markdown): string
    {
        return $markdown === null || $markdown === '' ? '' : (string) Str::markdown($markdown, ['html_input' => 'escape', 'allow_unsafe_links' => false]);
    }
}
