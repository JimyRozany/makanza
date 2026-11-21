<?php

namespace App\Enums;

enum RentalStatus: string
{
    case Upcoming = 'upcoming';
    case Active = 'active';
    case Ended = 'ended';
    case Cancelled = 'cancelled';

    public function isNonTerminal(): bool
    {
        return in_array($this, [self::Upcoming, self::Active], true);
    }

    public function isTerminal(): bool
    {
        return in_array($this, [self::Ended, self::Cancelled], true);
    }
}
