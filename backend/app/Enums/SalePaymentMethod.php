<?php

namespace App\Enums;

/** Stage R D101: how a sale listing may be paid (information only; MAKANZA collects nothing, D89). */
enum SalePaymentMethod: string
{
    case Cash = 'cash';
    case Installments = 'installments';
    case Both = 'both';
}
