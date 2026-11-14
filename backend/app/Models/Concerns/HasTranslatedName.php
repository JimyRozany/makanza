<?php

namespace App\Models\Concerns;

/**
 * For reference data with a default `name` and optional `name_translations` ({"ar": "..."}).
 */
trait HasTranslatedName
{
    public function localizedName(?string $locale = null): string
    {
        $locale ??= app()->getLocale();
        $translations = $this->name_translations ?? [];

        return $translations[$locale] ?? $this->name;
    }
}
