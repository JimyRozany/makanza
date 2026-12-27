<?php

namespace App\Enums;

enum RentalListingStatus: string
{
    case Draft = 'draft';
    case PendingReview = 'pending_review';
    case Published = 'published';
    case Rejected = 'rejected';
    case Paused = 'paused';
    case Expired = 'expired';
    case Closed = 'closed';
    case Archived = 'archived';

    /** Non-terminal listings hold the property's one sale / one rent slot (Stage R D93, D102). */
    public function isNonTerminal(): bool
    {
        return in_array($this, self::nonTerminal(), true);
    }

    /** @return list<self> */
    public static function nonTerminal(): array
    {
        return [self::Draft, self::PendingReview, self::Published, self::Paused, self::Expired];
    }

    /** Listings the owner may edit (pending_review waits for the admin; closed and archived are final). */
    public function isEditable(): bool
    {
        return in_array($this, [self::Draft, self::Rejected, self::Published, self::Paused, self::Expired], true);
    }
}
