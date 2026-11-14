<?php

namespace App\Models;

use App\Enums\LocationType;
use App\Models\Concerns\HasTranslatedName;
use Database\Factories\LocationFactory;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Location extends Model
{
    /** @use HasFactory<LocationFactory> */
    use HasFactory, HasTranslatedName;

    protected $fillable = [
        'parent_id', 'type', 'name', 'name_translations', 'slug', 'latitude', 'longitude', 'is_active',
    ];

    protected function casts(): array
    {
        return [
            'type' => LocationType::class,
            'name_translations' => 'array',
            'is_active' => 'boolean',
        ];
    }

    public function parent(): BelongsTo
    {
        return $this->belongsTo(self::class, 'parent_id');
    }

    public function children(): HasMany
    {
        return $this->hasMany(self::class, 'parent_id');
    }

    public function scopeActive(Builder $query): Builder
    {
        return $query->where('is_active', true);
    }

    /**
     * Ancestors from the root down to (and including) this location.
     *
     * @return list<self>
     */
    public function pathFromRoot(): array
    {
        $path = [$this];
        $node = $this;
        // Depth is bounded by the 5 location types; the guard also protects against bad data.
        for ($i = 0; $i < 6 && $node->parent_id; $i++) {
            $node = $node->parent()->first();
            if (! $node) {
                break;
            }
            array_unshift($path, $node);
        }

        return $path;
    }
}
