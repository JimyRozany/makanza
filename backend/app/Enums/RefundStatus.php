<?php

namespace App\Enums;

enum RefundStatus: string
{
    case Requested = 'requested';
    case Approved = 'approved';
    case Rejected = 'rejected';
    case Processed = 'processed';

    public function isTerminal(): bool
    {
        return in_array($this, [self::Rejected, self::Processed], true);
    }
}
