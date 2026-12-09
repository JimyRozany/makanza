<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * One referred user (8.4). pending → qualified (on the `referral.qualify_on` rental event, D84) → rewarded
 * (reward coupon issued to the referrer when reward settings are set); self-referrals are stored as rejected.
 */
class Referral extends Model
{
    protected function casts(): array
    {
        return ['qualified_at' => 'datetime'];
    }

    public function referrer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'referrer_id');
    }

    public function referred(): BelongsTo
    {
        return $this->belongsTo(User::class, 'referred_user_id');
    }

    public function code(): BelongsTo
    {
        return $this->belongsTo(ReferralCode::class, 'referral_code_id');
    }

    public function rewardCoupon(): BelongsTo
    {
        return $this->belongsTo(Coupon::class, 'reward_coupon_id');
    }

    public function qualifyingRental(): BelongsTo
    {
        return $this->belongsTo(Rental::class, 'qualifying_rental_id');
    }
}
