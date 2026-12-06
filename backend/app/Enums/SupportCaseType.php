<?php

namespace App\Enums;

enum SupportCaseType: string
{
    case Ticket = 'ticket';
    case Complaint = 'complaint';
    case Dispute = 'dispute';
}
