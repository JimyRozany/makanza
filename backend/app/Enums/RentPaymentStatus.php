<?php

namespace App\Enums;

enum RentPaymentStatus: string
{
    case Due = 'due';
    case PendingConfirmation = 'pending_confirmation';
    case Paid = 'paid';
    case Overdue = 'overdue';
    case Cancelled = 'cancelled';

    public function isUnpaid(): bool
    {
        return in_array($this, [self::Due, self::Overdue, self::PendingConfirmation], true);
    }

    public function isTerminal(): bool
    {
        return in_array($this, [self::Paid, self::Cancelled], true);
    }
}
