<?php

namespace App\Enums;

/** Stage R D102: who a rent listing is for (null for sale listings). */
enum ListingAudience: string
{
    case Family = 'family';
    case Student = 'student';
    case Commercial = 'commercial';
}
