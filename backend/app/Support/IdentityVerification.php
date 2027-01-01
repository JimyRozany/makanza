<?php

namespace App\Support;

use App\Exceptions\ApiException;
use App\Models\User;
use App\Models\VerificationRequest;

/**
 * D116 (owner, 2027-01-01): one identity verification per person (national ID front and back, `owner_identity`
 * request, approved by an admin) counts for both roles. Seekers need it before messaging an owner, requesting a
 * viewing or booking; advertisers keep the D106 gate (`AdvertiserGate`). Laravel is the security boundary.
 */
class IdentityVerification
{
    public const ERROR_CODE = 'identity_unverified';

    /** Latest identity request → status: none = unverified; pending or needs_info = pending; approved = verified. */
    private const STATUS_BY_REQUEST = ['pending' => 'pending', 'needs_info' => 'pending', 'approved' => 'verified', 'rejected' => 'rejected'];

    public static function latestRequest(User $user): ?VerificationRequest
    {
        return $user->relationLoaded('latestIdentityRequest')
            ? $user->latestIdentityRequest
            : $user->latestIdentityRequest()->first();
    }

    /**
     * An advertiser's profile mirrors the identity outcome (D106), so it wins when it exists; otherwise the
     * latest identity request decides.
     *
     * @return 'unverified'|'pending'|'verified'|'rejected'
     */
    public static function status(User $user): string
    {
        $profileStatus = $user->landlordProfile?->verification_status;
        if ($profileStatus !== null) {
            return $profileStatus instanceof \BackedEnum ? (string) $profileStatus->value : (string) $profileStatus;
        }

        $latest = self::latestRequest($user)?->status;
        $latest = $latest instanceof \BackedEnum ? (string) $latest->value : $latest;

        return $latest === null ? 'unverified' : self::STATUS_BY_REQUEST[$latest];
    }

    public static function isVerified(User $user): bool
    {
        return self::status($user) === 'verified';
    }

    /** D116: 403 `identity_unverified` until the seeker's identity is approved. */
    public static function assertSeekerVerified(User $user): void
    {
        if (! self::isVerified($user)) {
            throw new ApiException(
                self::ERROR_CODE,
                __('Verify your identity (national ID, front and back) before contacting owners, requesting viewings or booking.'),
                403,
            );
        }
    }
}
