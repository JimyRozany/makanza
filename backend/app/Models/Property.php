<?php

namespace App\Models;

use App\Enums\PropertyApprovalStatus;
use App\Enums\RecordStatus;
use App\Models\Concerns\HasStatusHistory;
use Database\Factories\PropertyFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Database\Eloquent\SoftDeletes;

class Property extends Model
{
    /** @use HasFactory<PropertyFactory> */
    use HasFactory, HasStatusHistory, SoftDeletes;

    /** landlord_id and status are never mass-assignable: they are set by the application. */
    protected $fillable = [
        'property_type_id', 'location_id', 'title', 'description', 'address_line',
        'postal_code', 'latitude', 'longitude', 'hide_exact_address',
    ];

    protected function casts(): array
    {
        return [
            'status' => RecordStatus::class,
            'approval_status' => PropertyApprovalStatus::class,
            'hide_exact_address' => 'boolean',
            'is_featured' => 'boolean',
            'approval_reviewed_at' => 'datetime',
            'featured_at' => 'datetime',
        ];
    }

    public function landlord(): BelongsTo
    {
        return $this->belongsTo(User::class, 'landlord_id');
    }

    public function propertyType(): BelongsTo
    {
        return $this->belongsTo(PropertyType::class);
    }

    public function location(): BelongsTo
    {
        return $this->belongsTo(Location::class);
    }

    public function units(): HasMany
    {
        return $this->hasMany(PropertyUnit::class);
    }

    public function images(): HasMany
    {
        return $this->hasMany(PropertyImage::class)->orderBy('sort_order')->orderBy('id');
    }

    public function coverImage(): HasOne
    {
        return $this->hasOne(PropertyImage::class)->where('is_cover', true);
    }

    public function amenities(): BelongsToMany
    {
        return $this->belongsToMany(Amenity::class, 'property_amenities');
    }

    public function nearbyPlaces(): BelongsToMany
    {
        return $this->belongsToMany(NearbyPlace::class, 'property_nearby_places')
            ->withPivot(['distance_m', 'walking_minutes']);
    }

    public function isArchived(): bool
    {
        return $this->status === RecordStatus::Archived;
    }

    public function getDisplayStatusAttribute(): string
    {
        if ($this->isArchived()) {
            return 'inactive';
        }
        if ($this->approval_status === PropertyApprovalStatus::Pending) {
            return 'pending';
        }
        if ($this->approval_status === PropertyApprovalStatus::Rejected) {
            return 'rejected';
        }

        return 'rented';
    }
}
