<?php

namespace App\Models;

use App\Enums\Furnishing;
use App\Enums\RecordStatus;
use App\Enums\RentalMode;
use App\Models\Concerns\HasStatusHistory;
use Database\Factories\PropertyUnitFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

class PropertyUnit extends Model
{
    /** @use HasFactory<PropertyUnitFactory> */
    use HasFactory, HasStatusHistory, SoftDeletes;

    /** property_id and status are set by the application, never mass-assigned. */
    protected $fillable = [
        'name', 'bedrooms', 'bathrooms', 'area_sqm', 'floor', 'furnishing', 'max_occupants', 'description', 'rental_mode',
        'floors_count', 'frontage_width_m', 'utilities', 'allowed_activity',
    ];

    protected function casts(): array
    {
        return [
            'status' => RecordStatus::class,
            'rental_mode' => RentalMode::class,
            'furnishing' => Furnishing::class,
            'bedrooms' => 'integer',
            'floor' => 'integer',
            'max_occupants' => 'integer',
            'floors_count' => 'integer',
            'utilities' => 'array',
        ];
    }

    public function property(): BelongsTo
    {
        return $this->belongsTo(Property::class);
    }

    public function amenities(): BelongsToMany
    {
        return $this->belongsToMany(Amenity::class, 'unit_amenities', 'unit_id');
    }

    public function rooms(): HasMany
    {
        return $this->hasMany(Room::class, 'unit_id');
    }

    public function isArchived(): bool
    {
        return $this->status === RecordStatus::Archived;
    }
}
