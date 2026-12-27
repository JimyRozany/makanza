<?php

namespace App\Queries;

use App\Enums\ListingPurpose;
use App\Enums\RecordStatus;
use App\Enums\RentalListingStatus;
use App\Enums\RentalMode;
use App\Enums\RentalStatus;
use App\Models\RentalListing;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Query\Builder as QueryBuilder;
use Illuminate\Support\Facades\DB;

class ListingSearch
{
    /** @param array<string, mixed> $filters */
    public function query(array $filters = []): Builder
    {
        $query = RentalListing::query()
            ->with([
                'unit.property.location',
                'unit.property.propertyType',
                'unit.property.coverImage',
                'unit.property.latestOwnershipRequest',
                'unit.property.nearbyPlaces' => fn ($places) => $places->active()->with('location'),
                'unit.property.amenities',
                'unit.amenities',
                'unit.rooms' => fn ($rooms) => $rooms->where('status', RecordStatus::Active)->orderBy('name'),
                'unit.rooms.beds' => fn ($beds) => $beds->where('status', RecordStatus::Active)->orderBy('label'),
                'unit.property.landlord.landlordProfile',
            ])
            ->where('status', RentalListingStatus::Published)
            ->whereHas('unit', function (Builder $unit): void {
                $unit->where('status', RecordStatus::Active)
                    ->whereHas('property', fn (Builder $property) => $property
                        ->where('status', RecordStatus::Active)
                        ->whereHas('landlord', fn (Builder $owner) => $owner->where('status', 'active'))
                        ->whereHas('images'));
            })
            // Stage R: a sale listing is always shown; a rent listing needs a free place (whole unit, or a priced room/bed).
            ->where(function (Builder $offer): void {
                $offer->where('purpose', ListingPurpose::Sale)
                    ->orWhere(fn (Builder $rent) => $rent->where('purpose', ListingPurpose::Rent)->whereHas('unit', function (Builder $unit): void {
                        $unit->where(function (Builder $modes): void {
                            $modes->where(fn (Builder $whole) => $whole->where('rental_mode', RentalMode::WholeUnit)
                                ->whereNotExists(fn (QueryBuilder $rental) => self::takingRentals($rental, 'unit', 'property_units.id')))
                                ->orWhere(fn (Builder $perRoom) => $perRoom->where('rental_mode', RentalMode::PerRoom)
                                    ->whereHas('rooms', fn (Builder $room) => $room->where('status', RecordStatus::Active)->whereNotNull('price_amount')
                                        ->whereNotExists(fn (QueryBuilder $rental) => self::takingRentals($rental, 'room', 'rooms.id'))))
                                ->orWhere(fn (Builder $perBed) => $perBed->where('rental_mode', RentalMode::PerBed)
                                    ->whereHas('rooms', fn (Builder $room) => $room->where('status', RecordStatus::Active)
                                        ->whereHas('beds', fn (Builder $bed) => $bed->where('status', RecordStatus::Active)->whereNotNull('price_amount')
                                            ->whereNotExists(fn (QueryBuilder $rental) => self::takingRentals($rental, 'bed', 'beds.id')))));
                        });
                    }));
            })
            ->when($filters['purpose'] ?? null, fn (Builder $query, string $purpose) => $query->where('purpose', $purpose))
            ->when($filters['audience'] ?? null, fn (Builder $query, string $audience) => $query->where('audience', $audience))
            ->when($filters['rental_mode'] ?? null, fn (Builder $query, string $mode) => $query->where('purpose', ListingPurpose::Rent)->whereHas('unit', fn (Builder $unit) => $unit->where('rental_mode', $mode)))
            ->when($filters['category'] ?? null, fn (Builder $query, string $category) => $query->whereHas('unit.property.propertyType', fn (Builder $type) => $type->where('category', $category)))
            ->when($filters['location_id'] ?? null, fn (Builder $query, int $id) => $query->whereHas('unit.property', fn (Builder $property) => $property->where('location_id', $id)))
            ->when($filters['property_type_id'] ?? null, fn (Builder $query, int $id) => $query->whereHas('unit.property', fn (Builder $property) => $property->where('property_type_id', $id)))
            ->when($filters['bedrooms'] ?? null, fn (Builder $query, int $count) => $query->whereHas('unit', fn (Builder $unit) => $unit->where('bedrooms', '>=', $count)))
            ->when($filters['bathrooms'] ?? null, fn (Builder $query, int $count) => $query->whereHas('unit', fn (Builder $unit) => $unit->where('bathrooms', '>=', $count)))
            ->when($filters['currency_code'] ?? null, fn (Builder $query, string $code) => $query->where('currency_code', $code))
            ->when(isset($filters['min_price']), fn (Builder $query) => $query->where('price_amount', '>=', $filters['min_price']))
            ->when(isset($filters['max_price']), fn (Builder $query) => $query->where('price_amount', '<=', $filters['max_price']))
            ->when($filters['amenity_ids'] ?? null, function (Builder $query, array $amenityIds): void {
                foreach ($amenityIds as $amenityId) {
                    $query->where(function (Builder $listing) use ($amenityId): void {
                        $listing->whereHas('unit.property.amenities', fn (Builder $amenities) => $amenities->where('amenities.id', $amenityId))
                            ->orWhereHas('unit.amenities', fn (Builder $amenities) => $amenities->where('amenities.id', $amenityId));
                    });
                }
            })
            ->when($filters['available_on'] ?? null, fn (Builder $query, string $date) => $query
                ->where(fn (Builder $from) => $from->whereNull('available_from')->orWhere('available_from', '<=', $date))
                ->where(fn (Builder $until) => $until->whereNull('available_until')->orWhere('available_until', '>=', $date)));

        if (isset($filters['university_latitude'], $filters['university_longitude'], $filters['max_distance_km'])) {
            $propertyLatitude = 'CASE WHEN distance_properties.hide_exact_address = 1 THEN distance_location.latitude ELSE COALESCE(distance_properties.latitude, distance_location.latitude) END';
            $propertyLongitude = 'CASE WHEN distance_properties.hide_exact_address = 1 THEN distance_location.longitude ELSE COALESCE(distance_properties.longitude, distance_location.longitude) END';
            $distance = '6371 * 2 * ASIN(SQRT(POWER(SIN((RADIANS('.$propertyLatitude.') - RADIANS(?)) / 2), 2) + COS(RADIANS(?)) * COS(RADIANS('.$propertyLatitude.')) * POWER(SIN((RADIANS('.$propertyLongitude.') - RADIANS(?)) / 2), 2)))';
            $universityLatitude = (float) $filters['university_latitude'];
            $universityLongitude = (float) $filters['university_longitude'];
            $radius = (float) $filters['max_distance_km'];
            $latitudeDelta = $radius / 111.045;
            $minLatitude = max(-90, $universityLatitude - $latitudeDelta);
            $maxLatitude = min(90, $universityLatitude + $latitudeDelta);
            $cosLatitude = abs(cos(deg2rad(max(abs($minLatitude), abs($maxLatitude)))));
            $longitudeDelta = $cosLatitude < 0.000001 ? 180 : min(180, $radius / (111.32 * $cosLatitude));
            $minLongitude = $universityLongitude - $longitudeDelta;
            $maxLongitude = $universityLongitude + $longitudeDelta;
            $applyLatitudeBounds = static function ($query, string $column) use ($minLatitude, $maxLatitude): void {
                $query->whereRaw($column.' BETWEEN CAST(? AS DECIMAL(10,7)) AND CAST(? AS DECIMAL(10,7))', [$minLatitude, $maxLatitude]);
            };
            $applyLongitudeBounds = static function ($query, string $column) use ($minLongitude, $maxLongitude): void {
                if ($minLongitude < -180) {
                    $query->whereRaw($column.' >= CAST(? AS DECIMAL(10,7))', [$minLongitude + 360])
                        ->orWhereRaw($column.' <= CAST(? AS DECIMAL(10,7))', [$maxLongitude]);
                } elseif ($maxLongitude > 180) {
                    $query->whereRaw($column.' >= CAST(? AS DECIMAL(10,7))', [$minLongitude])
                        ->orWhereRaw($column.' <= CAST(? AS DECIMAL(10,7))', [$maxLongitude - 360]);
                } else {
                    $query->whereRaw($column.' BETWEEN CAST(? AS DECIMAL(10,7)) AND CAST(? AS DECIMAL(10,7))', [$minLongitude, $maxLongitude]);
                }
            };
            $eligibleUnits = DB::table('property_units as distance_units')
                ->join('properties as distance_properties', 'distance_properties.id', '=', 'distance_units.property_id')
                ->join('locations as distance_location', 'distance_location.id', '=', 'distance_properties.location_id')
                ->where(function ($coordinates) use ($applyLatitudeBounds, $applyLongitudeBounds, $propertyLatitude, $propertyLongitude): void {
                    $coordinates->where(function ($exact) use ($applyLatitudeBounds, $applyLongitudeBounds): void {
                        $exact->where('distance_properties.hide_exact_address', false)
                            ->whereNotNull('distance_properties.latitude')
                            ->whereNotNull('distance_properties.longitude');
                        $applyLatitudeBounds($exact, 'distance_properties.latitude');
                        $exact->where(fn ($longitude) => $applyLongitudeBounds($longitude, 'distance_properties.longitude'));
                    })->orWhere(function ($hidden) use ($applyLatitudeBounds, $applyLongitudeBounds): void {
                        $hidden->where('distance_properties.hide_exact_address', true)
                            ->whereNotNull('distance_location.latitude')
                            ->whereNotNull('distance_location.longitude');
                        $applyLatitudeBounds($hidden, 'distance_location.latitude');
                        $hidden->where(fn ($longitude) => $applyLongitudeBounds($longitude, 'distance_location.longitude'));
                    })->orWhere(function ($fallback) use ($applyLatitudeBounds, $applyLongitudeBounds, $propertyLatitude, $propertyLongitude): void {
                        $fallback->where('distance_properties.hide_exact_address', false)
                            ->where(function ($missingPropertyCoordinates): void {
                                $missingPropertyCoordinates->whereNull('distance_properties.latitude')
                                    ->orWhereNull('distance_properties.longitude');
                            })
                            ->whereNotNull(DB::raw($propertyLatitude))
                            ->whereNotNull(DB::raw($propertyLongitude));
                        $applyLatitudeBounds($fallback, $propertyLatitude);
                        $fallback->where(fn ($longitude) => $applyLongitudeBounds($longitude, $propertyLongitude));
                    });
                })
                ->whereRaw($distance.' <= CAST(? AS DECIMAL(8,3))', [
                    $filters['university_latitude'],
                    $filters['university_latitude'],
                    $filters['university_longitude'],
                    $filters['max_distance_km'],
                ])
                ->select('distance_units.id');

            $query->whereIn('rental_listings.unit_id', $eligibleUnits);
        }

        return $query
            ->when(isset($filters['featured']), fn (Builder $query) => $query->whereHas('unit.property', fn (Builder $property) => filter_var($filters['featured'], FILTER_VALIDATE_BOOLEAN)
                ? $property->where('is_featured', true)->where(fn (Builder $q) => $q->whereNull('featured_until')->orWhere('featured_until', '>', now()))
                : $property->where(fn (Builder $q) => $q->where('is_featured', false)->orWhere('featured_until', '<=', now()))))
            ->when($filters['q'] ?? null, fn (Builder $query, string $term) => $query->where(function (Builder $search) use ($term): void {
                $like = '%'.addcslashes($term, '%_\\').'%';
                $search->where('title', 'like', $like)
                    ->orWhereHas('unit.property', fn (Builder $property) => $property->where('title', 'like', $like));
            }))
            ->when(($filters['sort'] ?? 'featured') === 'price_asc', fn (Builder $query) => $query->orderBy('price_amount')->orderBy('id'))
            ->when(($filters['sort'] ?? 'featured') === 'price_desc', fn (Builder $query) => $query->orderByDesc('price_amount')->orderByDesc('id'))
            ->when(($filters['sort'] ?? 'featured') === 'newest', fn (Builder $query) => $query->orderByDesc('published_at')->orderByDesc('id'))
            ->when(($filters['sort'] ?? 'featured') === 'featured', fn (Builder $query) => $query->orderByRaw('(SELECT CASE WHEN p.is_featured = 1 AND (p.featured_until IS NULL OR p.featured_until > ?) THEN 1 ELSE 0 END FROM properties p WHERE p.id = (SELECT u.property_id FROM property_units u WHERE u.id = rental_listings.unit_id)) DESC', [now()])->orderByDesc('published_at')->orderByDesc('id'));
    }

    /** Upcoming or active rentals of the given place. */
    private static function takingRentals(QueryBuilder $rental, string $rentableType, string $rentableIdColumn): void
    {
        $rental->selectRaw('1')->from('rentals')
            ->where('rentals.rentable_type', $rentableType)
            ->whereColumn('rentals.rentable_id', $rentableIdColumn)
            ->whereIn('rentals.status', [RentalStatus::Upcoming->value, RentalStatus::Active->value]);
    }
}
