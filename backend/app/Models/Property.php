<?php

namespace App\Models;

use App\Enums\RecordStatus;
use App\Enums\RentalMode;
use App\Enums\RentalStatus;
use App\Models\Concerns\HasStatusHistory;
use Database\Factories\PropertyFactory;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasManyThrough;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Database\Query\Builder as QueryBuilder;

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
            'hide_exact_address' => 'boolean',
            'is_featured' => 'boolean',
            'featured_at' => 'datetime',
            'featured_until' => 'datetime',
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

    /** Rental listings of every unit of this property. */
    public function listings(): HasManyThrough
    {
        return $this->hasManyThrough(RentalListing::class, PropertyUnit::class, 'property_id', 'unit_id');
    }

    public function units(): HasMany
    {
        return $this->hasMany(PropertyUnit::class);
    }

    /** Stage R D110 (2): the hidden 1:1 unit that holds the specs and the listings. */
    public function unit(): HasOne
    {
        return $this->hasOne(PropertyUnit::class)->oldestOfMany();
    }

    /** Latest ownership verification request; an approved one shows the "verified property" badge (D79, D103). */
    public function latestOwnershipRequest(): HasOne
    {
        return $this->hasOne(VerificationRequest::class, 'subject_id')
            ->where('subject_type', 'property')
            ->where('type', 'property_ownership')
            ->latestOfMany();
    }

    public function isVerified(): bool
    {
        return $this->latestOwnershipRequest?->status === 'approved';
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

        return static::query()->whereKey($this->getKey())->withFreePlace()->exists() ? 'available' : 'rented';
    }

    /**
     * Properties with at least one free place (BE-4, owner rule 2026-12-07). A place is what a unit rents out
     * (`RentableAvailability::unitSummary`): the unit itself (whole_unit), its active rooms (per_room) or the
     * active beds in its active rooms (per_bed), in an active unit. It is free when it has no upcoming or active rental.
     *
     * @param  Builder<Property>  $query
     */
    public function scopeWithFreePlace(Builder $query): void
    {
        $query->whereHas('units', function (Builder $units): void {
            $units->where('status', RecordStatus::Active)->where(function (Builder $modes): void {
                $modes->where(fn (Builder $unit) => $unit->where('rental_mode', RentalMode::WholeUnit)
                    ->whereNotExists(fn (QueryBuilder $rental) => self::takingRentals($rental, 'unit', 'property_units.id')))
                    ->orWhere(fn (Builder $unit) => $unit->where('rental_mode', RentalMode::PerRoom)
                        ->whereHas('rooms', fn (Builder $room) => $room->where('status', RecordStatus::Active)
                            ->whereNotExists(fn (QueryBuilder $rental) => self::takingRentals($rental, 'room', 'rooms.id'))))
                    ->orWhere(fn (Builder $unit) => $unit->where('rental_mode', RentalMode::PerBed)
                        ->whereHas('rooms', fn (Builder $room) => $room->where('status', RecordStatus::Active)
                            ->whereHas('beds', fn (Builder $bed) => $bed->where('status', RecordStatus::Active)
                                ->whereNotExists(fn (QueryBuilder $rental) => self::takingRentals($rental, 'bed', 'beds.id')))));
            });
        });
    }

    /** Upcoming or active rentals of the given place. */
    private static function takingRentals(QueryBuilder $rental, string $rentableType, string $rentableIdColumn): void
    {
        $rental->selectRaw('1')->from('rentals')
            ->where('rentals.rentable_type', $rentableType)
            ->whereColumn('rentals.rentable_id', $rentableIdColumn)
            ->whereIn('rentals.status', [RentalStatus::Upcoming->value, RentalStatus::Active->value]);
    }

    /** Campaign that placed this property in featured (8.2, #44). */
    public function featuredCampaign(): BelongsTo
    {
        return $this->belongsTo(Campaign::class, 'featured_campaign_id');
    }
}
