<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** One coupon applied to one commission (8.3). Immutable. */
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

    public function commission(): BelongsTo
    {
        return $this->belongsTo(Commission::class);
    }
}
