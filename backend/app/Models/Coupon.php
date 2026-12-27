<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * Subscription discount coupon (8.3, #42; Stage R D91: the commission target was replaced by `subscription`).
 * `redemptions_count` (runs started) only changes under a row lock in CouponService; `applies_months` monthly payments
 * are discounted per redemption.
 * Referral rewards (8.4) are single-use coupons issued to one user (`source` = referral).
 */
class Coupon extends Model
{
    protected $fillable = ['code', 'campaign_id', 'discount_type', 'value', 'currency_code', 'max_redemptions', 'per_user_limit', 'applies_months', 'valid_from', 'valid_until'];

    protected function casts(): array
    {
        return [
            'value' => 'decimal:3',
            'max_redemptions' => 'integer',
            'per_user_limit' => 'integer',
            'applies_months' => 'integer',
            'redemptions_count' => 'integer',
            'valid_from' => 'datetime',
            'valid_until' => 'datetime',
        ];
    }

    public function campaign(): BelongsTo
    {
        return $this->belongsTo(Campaign::class);
    }

    public function issuedTo(): BelongsTo
    {
        return $this->belongsTo(User::class, 'issued_to_user_id');
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function redemptions(): HasMany
    {
        return $this->hasMany(CouponRedemption::class);
    }
}
