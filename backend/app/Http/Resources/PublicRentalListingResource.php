<?php

namespace App\Http\Resources;

use App\Models\Amenity;
use App\Models\RentalListing;
use App\Models\Room;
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
                'is_featured' => (bool) $property->is_featured,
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
            'created_at' => $this->created_at?->toIso8601String(),
        ];
    }

    /**
     * Counts of the unit's rentables. Rentals arrive in Phase 5; until then every
     * active rentable is available, so available equals total.
     *
     * @return array{type: string, total: int, available: int}|null
     */
    private function rentablesSummary(): ?array
    {
        $unit = $this->unit;

        if (! $unit || $this->rentable_type === 'unit') {
            return null;
        }

        if ($this->rentable_type === 'room') {
            $total = $unit->rooms->count();

            return ['type' => 'room', 'total' => $total, 'available' => $total];
        }

        $beds = $unit->rooms->flatMap(fn (Room $room) => $room->beds);
        $total = $beds->count();

        return ['type' => 'bed', 'total' => $total, 'available' => $total];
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
