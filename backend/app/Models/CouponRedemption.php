<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** One coupon redemption (8.3). Immutable. Stage R: commissions were removed (D89); R8 links redemptions to subscriptions (D91). */
class CouponRedemption extends Model
{
    public const UPDATED_AT = null;

    protected function casts(): array
    {
        return ['discount_amount' => 'decimal:3'];
    }

    public function coupon(): BelongsTo
    {
        return $this->belongsTo(Coupon::class);
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
