<?php

namespace App\Models;

use App\Models\Concerns\HasTranslatedName;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class University extends Model
{
    use HasTranslatedName;

    protected $fillable = ['location_id', 'name', 'name_translations', 'slug', 'latitude', 'longitude', 'is_active'];

    protected function casts(): array
    {
        return ['name_translations' => 'array', 'is_active' => 'boolean'];
    }

    public function scopeActive(Builder $query): Builder
    {
        return $query->where('is_active', true);
    }

    public function location(): BelongsTo
    {
        return $this->belongsTo(Location::class);
    }

    public function faculties(): HasMany
    {
        return $this->hasMany(Faculty::class);
    }
}
