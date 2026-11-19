<?php

namespace App\Http\Resources;

use App\Models\RentalListing;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** @mixin RentalListing */
class PublicRentalListingResource extends JsonResource
{
    /** @return array<string, mixed> */
    public function toArray(Request $request): array
    {
        $unit = $this->unit;
        $property = $unit?->property;
        $cover = $property?->coverImage;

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
            'created_at' => $this->created_at?->toIso8601String(),
        ];
    }
}
