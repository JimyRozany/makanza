<?php

namespace App\Enums;

enum CommissionStatus: string
{
    case Due = 'due';
    case Collected = 'collected';
    case Waived = 'waived';

    public function isTerminal(): bool
    {
        return in_array($this, [self::Collected, self::Waived], true);
    }
}
