<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/**
 * FAQ entry (8.1, #40). `translations` = {"ar": {"question", "answer"}}.
 */
class Faq extends Model
{
    protected $fillable = ['question', 'answer', 'translations', 'category', 'sort_order', 'is_active'];

    protected function casts(): array
    {
        return ['translations' => 'array', 'is_active' => 'boolean', 'sort_order' => 'integer'];
    }

    /** @return array{question: string, answer: string} */
    public function localized(?string $locale = null): array
    {
        $t = $this->translations[$locale ?? app()->getLocale()] ?? [];

        return ['question' => ($t['question'] ?? null) ?: $this->question, 'answer' => ($t['answer'] ?? null) ?: $this->answer];
    }
}
