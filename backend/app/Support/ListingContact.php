<?php

namespace App\Support;

use App\Models\RentalListing;

/**
 * D111: the numbers a seeker sees once the owner accepted their viewing (D104) or booking request.
 * The listing's own numbers come first; an empty phone falls back to the advertiser's profile phone,
 * then to the account phone. WhatsApp has no fallback.
 */
class ListingContact
{
    /**
     * @return array{name: string, phone: string|null, whatsapp: string|null}|null
     */
    public static function forListing(?RentalListing $listing): ?array
    {
        $owner = $listing?->unit?->property?->landlord;
        if (! $owner) {
            return null;
        }

        return [
            'name' => $owner->landlordProfile?->display_name ?? $owner->name,
            'phone' => $listing->contact_phone ?? $owner->landlordProfile?->contact_phone ?? $owner->phone,
            'whatsapp' => $listing->contact_whatsapp,
        ];
    }
}
