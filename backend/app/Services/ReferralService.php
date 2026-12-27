<?php

namespace App\Services;

use App\Models\Coupon;
use App\Models\Referral;
use App\Models\ReferralCode;
use App\Models\Rental;
use App\Models\User;
use App\Support\SettingsRegistry;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Referral program (8.4, #43, D49/D84). Codes are created lazily; a referral is captured at sign-up, qualifies on the
 * referred student's first rental event named by `referral.qualify_on`, and rewards the referrer with a single-use
 * commission coupon only when the reward settings are set (unset = no reward, like commission settings).
 */
class ReferralService
{
    public function __construct(private SettingsRegistry $settings, private AuditLogger $audit) {}

    public function codeFor(User $user): ReferralCode
    {
        $existing = ReferralCode::query()->where('user_id', $user->id)->first();
        if ($existing !== null) {
            return $existing;
        }

        return DB::transaction(function () use ($user): ReferralCode {
            $code = ReferralCode::query()->lockForUpdate()->where('user_id', $user->id)->first();
            if ($code !== null) {
                return $code;
            }
            do {
                $value = Str::upper(Str::random(8));
            } while (! preg_match('/^[A-Z0-9]{8}$/', $value) || ReferralCode::query()->where('code', $value)->exists());
            $code = new ReferralCode;
            $code->forceFill(['user_id' => $user->id, 'code' => $value, 'is_active' => true])->save();

            return $code;
        });
    }

    /** Called inside the registration transaction. A code the referrer shares contact details with is a self-referral. */
    public function attach(User $referred, ReferralCode $code): Referral
    {
        $referrer = $code->user;
        $self = $referrer->id === $referred->id
            || Str::lower($referrer->email) === Str::lower($referred->email)
            || ($referrer->phone !== null && $referred->phone !== null && preg_replace('/\D+/', '', $referrer->phone) === preg_replace('/\D+/', '', $referred->phone));
        $referral = new Referral;
        $referral->forceFill([
            'referrer_id' => $referrer->id, 'referred_user_id' => $referred->id, 'referral_code_id' => $code->id,
            'status' => $self ? 'rejected' : 'pending', 'rejection_reason' => $self ? 'self_referral' : null,
        ])->save();
        $this->audit->record($self ? 'referral.rejected' : 'referral.created', $referral, null, ['status' => $referral->status, 'reason' => $referral->rejection_reason]);

        return $referral;
    }

    /** Rental lifecycle hook: `$event` is `rental_created` or `rental_started`. Idempotent; only a pending referral moves. */
    public function onRentalEvent(Rental $rental, string $event): void
    {
        if (! $this->settings->value('referral.enabled') || ($this->settings->value('referral.qualify_on') ?? 'rental_started') !== $event) {
            return;
        }
        $id = Referral::query()->where('referred_user_id', $rental->student_id)->where('status', 'pending')->value('id');
        if ($id === null) {
            return;
        }
        DB::transaction(function () use ($id, $rental): void {
            $referral = Referral::query()->lockForUpdate()->find($id);
            if ($referral === null || $referral->status !== 'pending') {
                return;
            }
            $referral->forceFill(['status' => 'qualified', 'qualified_at' => now(), 'qualifying_rental_id' => $rental->id])->save();
            $this->audit->record('referral.qualified', $referral, ['status' => 'pending'], ['status' => 'qualified', 'rental_id' => $rental->id]);

            $coupon = $this->issueReward($referral);
            if ($coupon !== null) {
                $referral->forceFill(['status' => 'rewarded', 'reward_coupon_id' => $coupon->id])->save();
                $this->audit->record('referral.rewarded', $referral, ['status' => 'qualified'], ['status' => 'rewarded', 'coupon' => $coupon->code]);
            }
        });
    }

    private function issueReward(Referral $referral): ?Coupon
    {
        $type = $this->settings->value('referral.reward_type');
        $value = $this->settings->value('referral.reward_value');
        $currency = $this->settings->value('referral.reward_currency');
        if ($type === null || $value === null || ($type === 'fixed' && $currency === null)) {
            return null;
        }
        $days = $this->settings->value('referral.reward_valid_days');
        do {
            $code = 'REF-'.Str::upper(Str::random(8));
        } while (Coupon::query()->where('code', $code)->exists());
        $coupon = new Coupon([
            'code' => $code, 'discount_type' => $type, 'value' => (string) $value,
            'currency_code' => $type === 'fixed' ? $currency : null,
            'max_redemptions' => 1, 'per_user_limit' => 1,
            'valid_until' => $days ? now()->addDays((int) $days) : null,
        ]);
        $coupon->forceFill(['status' => 'active', 'source' => 'referral', 'target' => 'subscription', 'issued_to_user_id' => $referral->referrer_id])->save();

        return $coupon;
    }
}
