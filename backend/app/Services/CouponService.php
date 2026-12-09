<?php

namespace App\Services;

use App\Enums\CommissionStatus;
use App\Exceptions\ApiException;
use App\Models\Commission;
use App\Models\Coupon;
use App\Models\CouponRedemption;
use App\Models\User;
use App\Support\Money;
use Illuminate\Support\Facades\DB;

/**
 * Coupon redemption against a student's `due` commission (8.3, scenario 28). Locks the commission, then the coupon,
 * so limits hold under concurrent redemptions; the UNIQUE commission_id on redemptions is the final guard.
 */
class CouponService
{
    public function __construct(private AuditLogger $audit) {}

    public function redeem(User $student, string $code, int $commissionId): Commission
    {
        return DB::transaction(function () use ($student, $code, $commissionId): Commission {
            $commission = Commission::query()->lockForUpdate()->find($commissionId);
            if ($commission === null || $commission->payer_type !== 'student' || $commission->payer_id !== $student->id) {
                throw new ApiException('not_found', 'Commission not found.', 404);
            }
            if ($commission->status !== CommissionStatus::Due) {
                throw new ApiException('invalid_transition', 'Only a due commission can be discounted.', 422);
            }
            if ($commission->coupon_id !== null) {
                throw new ApiException('coupon_already_applied', 'A coupon was already applied to this commission.', 409);
            }

            $couponId = Coupon::query()->where('code', mb_strtoupper(trim($code)))->value('id');
            $coupon = $couponId ? Coupon::query()->lockForUpdate()->find($couponId) : null;
            $this->assertUsable($coupon, $student, $commission);

            $amountMinor = Money::toMinor((string) $commission->amount);
            $discountMinor = $coupon->discount_type === 'percent'
                ? Money::percentOf($amountMinor, (string) $coupon->value)
                : Money::toMinor((string) $coupon->value);
            $discountMinor = min($discountMinor, $amountMinor);
            if ($discountMinor <= 0) {
                throw new ApiException('coupon_invalid', 'This coupon gives no discount on this commission.', 422);
            }
            $discount = Money::fromMinor($discountMinor);
            $before = (string) $commission->amount;

            $calculation = $commission->calculation;
            $calculation['coupon'] = ['code' => $coupon->code, 'type' => $coupon->discount_type, 'value' => (string) $coupon->value, 'gross' => $before, 'discount' => $discount, 'at' => now()->toIso8601String()];
            $commission->forceFill([
                'amount' => Money::fromMinor($amountMinor - $discountMinor),
                'discount_amount' => $discount,
                'coupon_id' => $coupon->id,
                'calculation' => $calculation,
            ])->save();

            $redemption = new CouponRedemption;
            $redemption->forceFill([
                'coupon_id' => $coupon->id, 'user_id' => $student->id, 'commission_id' => $commission->id,
                'discount_amount' => $discount, 'currency_code' => $commission->currency_code,
            ])->save();
            $coupon->increment('redemptions_count');

            $this->audit->record('coupon.redeemed', $commission, ['amount' => $before], ['amount' => (string) $commission->amount, 'discount' => $discount, 'coupon' => $coupon->code], $student);

            return $commission->refresh();
        });
    }

    /** Every failure reason is the same public error (scenario 28) so codes cannot be probed. */
    private function assertUsable(?Coupon $coupon, User $student, Commission $commission): void
    {
        $invalid = fn () => new ApiException('coupon_invalid', 'This coupon is not valid.', 422);
        if ($coupon === null || $coupon->status !== 'active' || $coupon->target !== 'commission') {
            throw $invalid();
        }
        if (($coupon->valid_from !== null && $coupon->valid_from->isFuture()) || ($coupon->valid_until !== null && $coupon->valid_until->isPast())) {
            throw $invalid();
        }
        if ($coupon->issued_to_user_id !== null && $coupon->issued_to_user_id !== $student->id) {
            throw $invalid();
        }
        if ($coupon->max_redemptions !== null && $coupon->redemptions_count >= $coupon->max_redemptions) {
            throw $invalid();
        }
        if ($coupon->per_user_limit !== null && CouponRedemption::query()->where('coupon_id', $coupon->id)->where('user_id', $student->id)->count() >= $coupon->per_user_limit) {
            throw $invalid();
        }
        if ($coupon->discount_type === 'fixed' && $coupon->currency_code !== $commission->currency_code) {
            throw $invalid();
        }
        if ($coupon->campaign_id !== null && $coupon->campaign()->value('status') !== 'active') {
            throw $invalid();
        }
    }
}
