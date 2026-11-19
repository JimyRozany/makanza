<?php

namespace App\Enums;

enum RentalListingStatus: string
{
    case Draft = 'draft';
    case PendingReview = 'pending_review';
    case Published = 'published';
    case Rejected = 'rejected';
    case Paused = 'paused';
    case Archived = 'archived';

    public function isNonTerminal(): bool
    {
        return in_array($this, [self::Draft, self::PendingReview, self::Published, self::Paused], true);
    }
}
