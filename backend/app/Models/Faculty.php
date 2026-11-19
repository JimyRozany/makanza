<?php

namespace App\Models;

use App\Models\Concerns\HasTranslatedName;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class Faculty extends Model
{
    use HasTranslatedName;

    protected $fillable = ['university_id', 'name', 'name_translations', 'slug', 'is_active'];

    protected function casts(): array
    {
        return ['name_translations' => 'array', 'is_active' => 'boolean'];
    }

    public function scopeActive(Builder $query): Builder
    {
        return $query->where('is_active', true);
    }

    public function university(): BelongsTo
    {
        return $this->belongsTo(University::class);
    }
}
