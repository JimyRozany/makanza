<?php

namespace App\Enums;

/** Stage R D101/D102: property type category; decides the spec fields and allowed listing audiences. */
enum PropertyCategory: string
{
    case Residential = 'residential';
    case Commercial = 'commercial';

    /** @return list<ListingAudience> */
    public function rentAudiences(): array
    {
        return $this === self::Commercial
            ? [ListingAudience::Commercial]
            : [ListingAudience::Family, ListingAudience::Student];
    }
}
