<?php

namespace App\Support;

/** Registry of system alerts a staff user with `alerts.receive` can subscribe to (default: subscribed). */
class SystemAlerts
{
    /** @var array<string, string> */
    public const KEYS = [
        'listing_pending_review' => 'A listing is waiting for review',
        'payment_overdue' => 'Rent payments became overdue',
    ];
}
