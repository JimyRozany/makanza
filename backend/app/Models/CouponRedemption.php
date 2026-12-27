<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** One coupon redemption (8.3). Immutable. Stage R: commissions were removed (D89); R8 links each redemption to one discounted subscription request (D91). */
class CouponRedemption extends Model
{
    public const UPDATED_AT = null;

    protected function casts(): array
    {
        return ['discount_amount' => 'decimal:3', 'month_number' => 'integer'];
    }

    public function coupon(): BelongsTo
    {
        return $this->belongsTo(Coupon::class);
    }

    public function subscriptionRequest(): BelongsTo
    {
        return $this->belongsTo(SubscriptionRequest::class);
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
