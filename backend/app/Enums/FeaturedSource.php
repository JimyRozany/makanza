<?php

namespace App\Enums;

/** Stage R D94: how a listing got its featured placement. */
enum FeaturedSource: string
{
    /** One plan credit = 7 days, chosen by the advertiser. */
    case Credit = 'credit';
    /** Placed by an admin without a campaign. */
    case Admin = 'admin';
    /** Placed by an admin inside an active `featured` campaign; ends with it. */
    case Campaign = 'campaign';
}
