<?php

namespace App\Http\Resources;

use App\Models\Favorite;
use App\Services\RentableAvailability;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** @mixin Favorite */
class FavoriteResource extends JsonResource
{
    /** @return array<string, mixed> */
    public function toArray(Request $request): array
    {
        $listing = $this->listing;

        return [
            'id' => $this->id,
            'listing_id' => $this->rental_listing_id,
            'available' => $listing ? app(RentableAvailability::class)->listingIsAvailable($listing) : false,
            'listing' => $listing ? new PublicRentalListingResource($listing) : null,
            'created_at' => $this->created_at?->toIso8601String(),
        ];
    }
}
