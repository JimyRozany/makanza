<?php

namespace App\Enums;

/** Stage R D101: what the listing offers. */
enum ListingPurpose: string
{
    case Sale = 'sale';
    case Rent = 'rent';
}
