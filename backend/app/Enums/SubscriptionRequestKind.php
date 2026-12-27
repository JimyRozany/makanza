<?php

namespace App\Enums;

/** Stage R D90, D98: what a subscription request asks for; the server derives it from the current subscription. */
enum SubscriptionRequestKind: string
{
    case New = 'new';
    case Renewal = 'renewal';
    case Upgrade = 'upgrade';
    case Downgrade = 'downgrade';
}
