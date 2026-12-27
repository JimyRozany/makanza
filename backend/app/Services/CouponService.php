<?php

namespace App\Services;

use App\Enums\SubscriptionRequestKind;
use App\Exceptions\ApiException;
use App\Models\Coupon;
use App\Models\CouponRedemption;
use App\Models\Plan;
use App\Models\SubscriptionRequest;
use App\Models\User;
use App\Support\Money;

/**
 * Subscription coupons (Stage R D91). A coupon discounts the subscription price (percent or fixed) on the request
 * the advertiser submits; the admin sees the discounted amount.
 *  - an explicit code starts a run (month 1) on a monthly payment (new, renewal, downgrade); upgrades (prorated
 *    difference) take no coupon
 *  - a coupon with `applies_months` = N discounts the advertiser's next N - 1 monthly payments too, without the
 *    code, while the coupon is not disabled
 *  - a coupon never makes the amount zero (a free month waits for the referral-reward decision)
 *  - a rejected or cancelled request releases its redemption
 * Every failure is the same public `coupon_invalid` so codes cannot be probed (scenario 28). `redemptions_count`
 * (runs started) only changes under the coupon row lock; lock order: user → subscription_request → coupon.
 */
class CouponService
{
    public const MAX_APPLIES_MONTHS = 12;

    public function __construct(private AuditLogger $audit) {}

    /**
     * The discount a request for this plan would get, or null without one.
     *
     * @return array{coupon: Coupon, month: int, discount: string, amount: string}|null
     */
    public function preview(User $user, Plan $plan, SubscriptionRequestKind $kind, string $amount, ?string $code, bool $lock = false): ?array
    {
        $code = $code === null ? '' : mb_strtoupper(trim($code));
        if ($code !== '') {
            $couponId = Coupon::query()->where('code', $code)->value('id');
            $coupon = $couponId ? $this->find((int) $couponId, $lock) : null;
            $this->assertUsable($coupon, $user, $plan, $kind);
            $discount = $this->discount($coupon, $amount);
            if ($discount === null) {
                throw $this->invalid();
            }

            return ['coupon' => $coupon, 'month' => 1, 'discount' => $discount, 'amount' => Money::fromMinor(Money::toMinor($amount) - Money::toMinor($discount))];
        }

        $carried = $this->carried($user, $plan, $kind, $lock);
        if ($carried === null) {
            return null;
        }
        [$coupon, $month] = $carried;
        $discount = $this->discount($coupon, $amount);

        return $discount === null ? null : ['coupon' => $coupon, 'month' => $month, 'discount' => $discount, 'amount' => Money::fromMinor(Money::toMinor($amount) - Money::toMinor($discount))];
    }

    /** @param array{coupon: Coupon, month: int, discount: string, amount: string} $preview */
    public function redeem(SubscriptionRequest $request, array $preview, User $user): void
    {
        $coupon = $preview['coupon'];
        $redemption = new CouponRedemption;
        $redemption->forceFill([
            'coupon_id' => $coupon->id, 'user_id' => $user->id, 'subscription_request_id' => $request->id, 'month_number' => $preview['month'],
            'discount_amount' => $preview['discount'], 'currency_code' => $request->currency_code,
        ])->save();
        if ($preview['month'] === 1) {
            $coupon->increment('redemptions_count');
        }
        $this->audit->record('coupon.redeemed', $request, ['amount' => Money::fromMinor(Money::toMinor((string) $request->amount) + Money::toMinor($preview['discount']))], [
            'amount' => (string) $request->amount, 'discount' => $preview['discount'], 'coupon' => $coupon->code, 'month' => $preview['month'],
        ], $user);
    }

    /** Called with the request locked, before it becomes rejected or cancelled. */
    public function release(SubscriptionRequest $request): void
    {
        $redemption = CouponRedemption::query()->where('subscription_request_id', $request->id)->first();
        if ($redemption === null) {
            return;
        }
        $coupon = $this->find((int) $redemption->coupon_id, true);
        $redemption->delete();
        if ((int) $redemption->month_number === 1 && $coupon !== null && $coupon->redemptions_count > 0) {
            $coupon->decrement('redemptions_count');
        }
    }

    /** @return array{0: Coupon, 1: int}|null the running coupon and the month this request would be */
    private function carried(User $user, Plan $plan, SubscriptionRequestKind $kind, bool $lock): ?array
    {
        if ($kind === SubscriptionRequestKind::Upgrade) {
            return null;
        }
        $last = CouponRedemption::query()->where('user_id', $user->id)->whereNotNull('subscription_request_id')->latest('id')->first();
        if ($last === null) {
            return null;
        }
        $coupon = $this->find((int) $last->coupon_id, $lock);
        if ($coupon === null || $coupon->status !== 'active' || (int) $last->month_number >= $coupon->applies_months) {
            return null;
        }
        if ($coupon->discount_type === 'fixed' && $coupon->currency_code !== $plan->currency_code) {
            return null;
        }

        return [$coupon, (int) $last->month_number + 1];
    }

    private function assertUsable(?Coupon $coupon, User $user, Plan $plan, SubscriptionRequestKind $kind): void
    {
        if ($coupon === null || $coupon->status !== 'active' || $coupon->target !== 'subscription' || $kind === SubscriptionRequestKind::Upgrade) {
            throw $this->invalid();
        }
        if (($coupon->valid_from !== null && $coupon->valid_from->isFuture()) || ($coupon->valid_until !== null && $coupon->valid_until->isPast())) {
            throw $this->invalid();
        }
        if ($coupon->issued_to_user_id !== null && $coupon->issued_to_user_id !== $user->id) {
            throw $this->invalid();
        }
        if ($coupon->max_redemptions !== null && $coupon->redemptions_count >= $coupon->max_redemptions) {
            throw $this->invalid();
        }
        if ($coupon->per_user_limit !== null && CouponRedemption::query()->where('coupon_id', $coupon->id)->where('user_id', $user->id)
            ->whereNotNull('subscription_request_id')->where('month_number', 1)->count() >= $coupon->per_user_limit) {
            throw $this->invalid();
        }
        if ($coupon->discount_type === 'fixed' && $coupon->currency_code !== $plan->currency_code) {
            throw $this->invalid();
        }
        if ($coupon->campaign_id !== null && $coupon->campaign()->value('status') !== 'active') {
            throw $this->invalid();
        }
    }

    /** The discount, or null when it would be zero or would cover the whole amount. */
    private function discount(Coupon $coupon, string $amount): ?string
    {
        $amountMinor = Money::toMinor($amount);
        $discountMinor = $coupon->discount_type === 'percent'
            ? Money::percentOf($amountMinor, (string) $coupon->value)
            : Money::toMinor((string) $coupon->value);

        return $discountMinor <= 0 || $discountMinor >= $amountMinor ? null : Money::fromMinor($discountMinor);
    }

    private function find(int $id, bool $lock): ?Coupon
    {
        $query = Coupon::query();
        if ($lock) {
            $query->lockForUpdate();
        }

        return $query->find($id);
    }

    private function invalid(): ApiException
    {
        $message = 'This coupon is not valid.';

        return new ApiException('coupon_invalid', $message, 422, ['coupon_code' => [$message]]);
    }
}
