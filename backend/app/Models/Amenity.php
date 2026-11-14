<?php

namespace App\Models;

use App\Models\Concerns\HasTranslatedName;
use Database\Factories\AmenityFactory;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class Amenity extends Model
{
    /** @use HasFactory<AmenityFactory> */
    use HasFactory, HasTranslatedName;

    protected $fillable = ['key', 'name', 'name_translations', 'icon', 'category', 'sort_order', 'is_active'];

    protected function casts(): array
    {
        return [
            'name_translations' => 'array',
            'sort_order' => 'integer',
            'is_active' => 'boolean',
        ];
    }

    public function scopeActive(Builder $query): Builder
    {
        return $query->where('is_active', true);
    }
}
