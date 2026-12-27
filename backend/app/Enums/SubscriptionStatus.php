<?php

namespace App\Enums;

/** Stage R D98: a paid subscription runs its 30 days, then a grace period, then ends (the advertiser is on Free). */
enum SubscriptionStatus: string
{
    case Active = 'active';
    case Grace = 'grace';
    case Ended = 'ended';
}
