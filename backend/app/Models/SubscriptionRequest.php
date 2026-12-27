<?php

namespace App\Models;

use App\Enums\SubscriptionRequestKind;
use App\Enums\SubscriptionRequestStatus;
use Database\Factories\SubscriptionRequestFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * A manual payment for a plan (Stage R D90): the advertiser pays outside MAKANZA, uploads the receipt (private
 * disk) and an admin approves or rejects. Status changes only through SubscriptionService.
 */
class SubscriptionRequest extends Model
{
    /** @use HasFactory<SubscriptionRequestFactory> */
    use HasFactory;

    protected $fillable = ['payment_method', 'payment_reference'];

    protected function casts(): array
    {
        return [
            'kind' => SubscriptionRequestKind::class,
            'status' => SubscriptionRequestStatus::class,
            'amount' => 'decimal:3',
            'discount_amount' => 'decimal:3',
            'size_bytes' => 'integer',
            'reviewed_at' => 'datetime',
        ];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function coupon(): BelongsTo
    {
        return $this->belongsTo(Coupon::class);
    }

    public function plan(): BelongsTo
    {
        return $this->belongsTo(Plan::class);
    }

    public function reviewer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'reviewed_by');
    }

    public function subscription(): BelongsTo
    {
        return $this->belongsTo(Subscription::class);
    }
}
