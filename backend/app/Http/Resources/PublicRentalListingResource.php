<?php

namespace App\Http\Resources;

use App\Enums\ListingPurpose;
use App\Enums\RentalMode;
use App\Enums\RentalStatus;
use App\Models\Amenity;
use App\Models\Rental;
use App\Models\RentalListing;
use App\Models\Review;
use App\Services\RentableAvailability;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;
use Illuminate\Support\Collection;

/** @mixin RentalListing */
class PublicRentalListingResource extends JsonResource
{
    /** @return array<string, mixed> */
    public function toArray(Request $request): array
    {
        $unit = $this->unit;
        $property = $unit?->property;
        $cover = $property?->coverImage;
        $owner = $property?->landlord;
        $sale = $this->purpose === ListingPurpose::Sale;

        return [
            'id' => $this->id,
            'slug' => $this->slug,
            'title' => $this->title,
            'description' => $this->description,
            // Stage R D101/D102: the offer.
            'purpose' => $this->purpose?->value,
            'audience' => $this->audience?->value,
            'rental_mode' => $this->rentalMode()->value,
            'price' => ['amount' => $this->price_amount, 'currency' => $this->currency_code],
            'price_negotiable' => $sale ? (bool) $this->price_negotiable : null,
            'payment_method' => $sale ? $this->payment_method?->value : null,
            'installment_details' => $sale ? $this->installment_details : null,
            'deposit' => $this->deposit_amount === null ? null : ['amount' => $this->deposit_amount, 'currency' => $this->currency_code],
            'min_duration_months' => $this->min_duration_months,
            'included_utilities' => $this->included_utilities ?? [],
            'available_from' => $this->available_from?->toDateString(),
            'available_until' => $this->available_until?->toDateString(),
            'published_at' => $this->published_at?->toIso8601String(),
            // Stage R D94: featuring moved from the property to the listing.
            'is_featured' => $this->isFeatured(),
            'property' => $property ? [
                'title' => $property->title,
                'description' => $property->description,
                // D114: owner-typed amenities, shown as written next to `amenities`.
                'custom_amenities' => $property->custom_amenities ?? [],
                'category' => $property->propertyType?->category?->value ?? 'residential',
                'property_type' => $property->propertyType?->localizedName(),
                'property_type_key' => $property->propertyType?->key,
                'location' => $property->location ? new LocationResource($property->location) : null,
                'address_line' => $property->hide_exact_address ? null : $property->address_line,
                'hide_exact_address' => (bool) $property->hide_exact_address,
                'verified' => $property->isVerified(),
                'cover_image' => $cover ? [
                    'url' => $cover->url(),
                    'alt_text' => $cover->alt_text,
                    'width' => $cover->width,
                    'height' => $cover->height,
                ] : null,
                'nearby_places' => NearbyPlaceResource::collection($property->nearbyPlaces),
            ] : null,
            'unit' => $unit ? [
                'bedrooms' => $unit->bedrooms,
                'bathrooms' => $unit->bathrooms,
                'area_sqm' => $unit->area_sqm,
                'floor' => $unit->floor,
                'furnishing' => $unit->furnishing?->value,
                'max_occupants' => $unit->max_occupants,
                'floors_count' => $unit->floors_count,
                'frontage_width_m' => $unit->frontage_width_m,
                'utilities' => $unit->utilities,
                'allowed_activity' => $unit->allowed_activity,
            ] : null,
            'places' => $this->places(),
            'rentables_summary' => $this->rentablesSummary(),
            'amenities' => AmenityResource::collection($this->combinedAmenities()),
            'owner' => $owner ? [
                'display_name' => $owner->landlordProfile?->display_name ?? $owner->name,
                'verified' => $owner->landlordProfile?->verification_status?->value === 'verified',
            ] : null,
            'review_summary' => $this->reviewSummary(),
            'created_at' => $this->created_at?->toIso8601String(),
        ];
    }

    /**
     * Stage R D93: the rooms (per_room) or beds (per_bed) of the listing with their own price and availability.
     *
     * @return list<array{type: string, id: int, name: string, room_name: string|null, capacity: int, price: array{amount: string, currency: string}|null, state: string}>|null
     */
    private function places(): ?array
    {
        $unit = $this->unit;
        $mode = $this->rentalMode();
        if (! $unit || $mode === RentalMode::WholeUnit) {
            return null;
        }
        $type = $mode === RentalMode::PerRoom ? 'room' : 'bed';
        $rows = [];
        foreach ($unit->rooms as $room) {
            if ($type === 'room') {
                $rows[] = ['type' => 'room', 'id' => $room->id, 'name' => $room->name, 'room_name' => null, 'capacity' => (int) $room->capacity, 'price_amount' => $room->price_amount];

                continue;
            }
            foreach ($room->beds as $bed) {
                $rows[] = ['type' => 'bed', 'id' => $bed->id, 'name' => $bed->label, 'room_name' => $room->name, 'capacity' => 1, 'price_amount' => $bed->price_amount];
            }
        }
        $taken = Rental::query()->where('rentable_type', $type)->whereIn('rentable_id', array_column($rows, 'id'))
            ->whereIn('status', [RentalStatus::Upcoming, RentalStatus::Active])->get(['rentable_id', 'status'])
            ->groupBy('rentable_id')
            ->map(fn ($rentals) => $rentals->contains(fn (Rental $rental) => $rental->status === RentalStatus::Active) ? 'occupied' : 'reserved');

        return array_map(fn (array $row): array => [
            'type' => $row['type'],
            'id' => $row['id'],
            'name' => $row['name'],
            'room_name' => $row['room_name'],
            'capacity' => $row['capacity'],
            'price' => $row['price_amount'] === null ? null : ['amount' => $row['price_amount'], 'currency' => $this->currency_code],
            'state' => $row['price_amount'] === null ? 'unavailable' : ($taken[$row['id']] ?? 'available'),
        ], $rows);
    }

    /** @return array{average: float|null, count: int, distribution: array<int, int>} */
    private function reviewSummary(): array
    {
        $propertyId = $this->unit?->property_id;
        if (! $propertyId) {
            return ['average' => null, 'count' => 0, 'distribution' => [1 => 0, 2 => 0, 3 => 0, 4 => 0, 5 => 0]];
        }

        return Review::publishedSummaryForProperty($propertyId);
    }

    /**
     * Counts of the listing's places using the derived availability rules (per-room/per-bed listings only).
     *
     * @return array{type: string, total: int, available: int, reserved: int, occupied: int}|null
     */
    private function rentablesSummary(): ?array
    {
        $unit = $this->unit;
        $mode = $this->rentalMode();
        if (! $unit || $mode === RentalMode::WholeUnit) {
            return null;
        }
        $summary = app(RentableAvailability::class)->unitSummary($unit);

        return [
            'type' => $mode === RentalMode::PerRoom ? 'room' : 'bed',
            'total' => $summary['total'],
            'available' => $summary['available'],
            'reserved' => $summary['reserved'],
            'occupied' => $summary['occupied'],
        ];
    }

    /**
     * Amenities attached to the property or to the listing's unit.
     *
     * @return Collection<int, Amenity>
     */
    private function combinedAmenities(): Collection
    {
        $propertyAmenities = $this->unit?->property?->amenities ?? collect();
        $unitAmenities = $this->unit?->amenities ?? collect();

        return $propertyAmenities->merge($unitAmenities)->unique('id')->sortBy('sort_order')->values();
    }
}
