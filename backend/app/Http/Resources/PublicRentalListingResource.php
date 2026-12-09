<?php

namespace App\Http\Resources;

use App\Models\Amenity;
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

        return [
            'id' => $this->id,
            'slug' => $this->slug,
            'title' => $this->title,
            'description' => $this->description,
            'rentable' => [
                'type' => $this->rentable_type,
                'id' => $this->rentable_id,
                'name' => $this->rentable?->name ?? $this->rentable?->label,
                'capacity' => $this->rentable_type === 'room' ? $this->rentable?->capacity : ($this->rentable_type === 'bed' ? 1 : null),
            ],
            'price' => ['amount' => $this->price_amount, 'currency' => $this->currency_code],
            'rental_period' => $this->rental_period,
            'deposit' => $this->deposit_amount === null ? null : ['amount' => $this->deposit_amount, 'currency' => $this->currency_code],
            'available_from' => $this->available_from?->toDateString(),
            'available_until' => $this->available_until?->toDateString(),
            'published_at' => $this->published_at?->toIso8601String(),
            'property' => $property ? [
                'title' => $property->title,
                'description' => $property->description,
                'property_type' => $property->propertyType?->localizedName(),
                'location' => $property->location ? new LocationResource($property->location) : null,
                'address_line' => $property->hide_exact_address ? null : $property->address_line,
                'hide_exact_address' => (bool) $property->hide_exact_address,
                'is_featured' => (bool) $property->is_featured && ($property->featured_until === null || $property->featured_until->isFuture()),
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
                'furnishing' => $unit->furnishing?->value,
            ] : null,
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

    /** @return array{average: float|null, count: int, distribution: array<int, int>} */
    private function reviewSummary(): array
    {
        $propertyId = $this->unit?->property_id;
        if (! $propertyId) {
            return ['average' => null, 'count' => 0, 'distribution' => [1 => 0, 2 => 0, 3 => 0, 4 => 0, 5 => 0]];
        }

        $query = Review::query()
            ->where('reviewable_type', 'property')
            ->where('reviewable_id', $propertyId)
            ->where('status', 'published');

        $count = (clone $query)->count();
        $average = $count > 0 ? round((float) (clone $query)->avg('rating'), 2) : null;
        $distribution = [];
        for ($rating = 1; $rating <= 5; $rating++) {
            $distribution[$rating] = (clone $query)->where('rating', $rating)->count();
        }

        return ['average' => $average, 'count' => $count, 'distribution' => $distribution];
    }

    /**
     * Counts of the unit's rentables using the derived availability rules.
     *
     * @return array{type: string, total: int, available: int, reserved: int, occupied: int}|null
     */
    private function rentablesSummary(): ?array
    {
        $unit = $this->unit;

        if (! $unit || $this->rentable_type === 'unit') {
            return null;
        }

        $summary = app(RentableAvailability::class)->unitSummary($unit);

        return [
            'type' => $this->rentable_type,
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
