<?php

namespace App\Models;

use App\Enums\PropertyCategory;
use App\Models\Concerns\HasTranslatedName;
use Database\Factories\PropertyTypeFactory;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class PropertyType extends Model
{
    /** @use HasFactory<PropertyTypeFactory> */
    use HasFactory, HasTranslatedName;

    protected $fillable = ['key', 'name', 'name_translations', 'category', 'allows_room_rental', 'sort_order', 'is_active'];

    protected function casts(): array
    {
        return [
            'name_translations' => 'array',
            'category' => PropertyCategory::class,
            'allows_room_rental' => 'boolean',
            'sort_order' => 'integer',
            'is_active' => 'boolean',
        ];
    }

    public function scopeActive(Builder $query): Builder
    {
        return $query->where('is_active', true);
    }
}
