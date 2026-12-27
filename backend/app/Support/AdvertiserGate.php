<?php

namespace App\Support;

use App\Enums\LandlordVerificationStatus;
use App\Exceptions\ApiException;
use App\Models\User;

/**
 * Stage R D106: an advertiser (landlord role) must have an approved `owner_identity` verification
 * before submitting or publishing listings, messaging seekers or accepting bookings and viewings.
 * Browsing, the profile, verification and drafts stay open. Laravel is the security boundary.
 */
class AdvertiserGate
{
    public const ERROR_CODE = 'identity_unverified';

    public static function isVerified(User $user): bool
    {
        return $user->landlordProfile?->verification_status === LandlordVerificationStatus::Verified;
    }

    public static function assertVerified(User $user): void
    {
        if (! self::isVerified($user)) {
            throw new ApiException(
                self::ERROR_CODE,
                app()->getLocale() === 'ar'
                    ? 'وثّق هويتك الأول عشان تعمل ده. لحد ما تتوثق تقدر تتصفح وتجهّز مسودات بس.'
                    : 'Verify your identity before doing this. You can still browse and prepare drafts.',
                403,
            );
        }
    }
}
