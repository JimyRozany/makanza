<?php

namespace App\Http\Resources;

use App\Models\Property;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** Owner/admin view of a property. Public listing views are separate resources (Phase 3d). */
class PropertyResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        /** @var Property $p */
        $p = $this->resource;

        return [
            'id' => $p->id,
            'title' => $p->title,
            'description' => $p->description,
            'property_type' => $p->relationLoaded('propertyType') ? new PropertyTypeResource($p->propertyType) : ['id' => $p->property_type_id],
            'location' => $p->relationLoaded('location') ? new LocationResource($p->location) : ['id' => $p->location_id],
            'address_line' => $p->address_line,
            'postal_code' => $p->postal_code,
            'latitude' => $p->latitude !== null ? (float) $p->latitude : null,
            'longitude' => $p->longitude !== null ? (float) $p->longitude : null,
            'hide_exact_address' => $p->hide_exact_address,
            'status' => $p->status->value,
            'approval_status' => $p->approval_status?->value ?? 'approved',
            'approval_reviewed_by' => $p->approval_reviewed_by,
            'approval_reviewed_at' => $p->approval_reviewed_at?->toIso8601String(),
            'approval_rejection_reason' => $p->approval_rejection_reason,
            'is_featured' => (bool) $p->is_featured,
            'featured_at' => $p->featured_at?->toIso8601String(),
            'featured_until' => $p->featured_until?->toIso8601String(),
            'featured_campaign_id' => $p->featured_campaign_id,
            'display_status' => $p->display_status,
            'amenities' => AmenityResource::collection($this->whenLoaded('amenities')),
            'nearby_places' => NearbyPlaceResource::collection($this->whenLoaded('nearbyPlaces')),
            'cover_image' => $this->whenLoaded('coverImage', fn () => $p->coverImage ? new PropertyImageResource($p->coverImage) : null),
            'images' => PropertyImageResource::collection($this->whenLoaded('images')),
            'units_count' => $this->whenCounted('units'),
            'pending_listings_count' => $this->whenHas('pending_listings_count'),
            'units' => PropertyUnitResource::collection($this->whenLoaded('units')),
            'landlord' => $this->whenLoaded('landlord', fn () => ['id' => $p->landlord->id, 'name' => $p->landlord->name]),
            'created_at' => $p->created_at?->toIso8601String(),
            'updated_at' => $p->updated_at?->toIso8601String(),
        ];
    }
}
