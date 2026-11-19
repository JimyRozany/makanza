<?php

namespace App\Models;

use App\Models\Concerns\HasTranslatedName;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;

class NearbyPlace extends Model
{
    use HasTranslatedName;

    protected $fillable = ['location_id', 'name', 'name_translations', 'category', 'address_line', 'latitude', 'longitude', 'is_active'];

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

    public function properties(): BelongsToMany
    {
        return $this->belongsToMany(Property::class, 'property_nearby_places')
            ->withPivot(['distance_m', 'walking_minutes']);
    }
}
