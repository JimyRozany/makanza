<?php

namespace App\Support;

/** Registry of system alerts a staff user with `alerts.receive` can subscribe to (default: subscribed). */
class SystemAlerts
{
    /** @var array<string, string> */
    public const KEYS = [
        'property_pending_approval' => 'A property is waiting for approval',
        'listing_pending_review' => 'A listing is waiting for review',
        'payment_overdue' => 'Rent payments became overdue',
        'refund_requested' => 'A refund was requested',
    ];
}
