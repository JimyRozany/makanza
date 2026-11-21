<?php

namespace App\Enums;

enum AppointmentStatus: string
{
    case Proposed = 'proposed';
    case Confirmed = 'confirmed';
    case Completed = 'completed';
    case Cancelled = 'cancelled';
    case NoShow = 'no_show';

    public function isOpen(): bool
    {
        return in_array($this, [self::Proposed, self::Confirmed], true);
    }

    public function isTerminal(): bool
    {
        return in_array($this, [self::Completed, self::Cancelled, self::NoShow], true);
    }
}
