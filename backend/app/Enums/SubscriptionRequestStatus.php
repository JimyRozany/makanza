<?php

namespace App\Enums;

/** Stage R D90: an admin approves (activates) or rejects a request; the advertiser may cancel it while pending. */
enum SubscriptionRequestStatus: string
{
    case Pending = 'pending';
    case Approved = 'approved';
    case Rejected = 'rejected';
    case Cancelled = 'cancelled';
}
