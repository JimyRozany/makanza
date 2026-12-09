<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Models\Referral;
use App\Services\ReferralService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/** `GET /me/referral` (8.4): the caller's code, counts and reward coupons. */
class ReferralController extends Controller
{
    public function show(Request $request, ReferralService $referrals): JsonResponse
    {
        $user = $request->user();
        $code = $referrals->codeFor($user);
        $counts = Referral::query()->where('referrer_id', $user->id)->selectRaw('status, count(*) as n')->groupBy('status')->pluck('n', 'status');
        $rewards = Referral::query()->where('referrer_id', $user->id)->whereNotNull('reward_coupon_id')->with('rewardCoupon')->latest('id')->limit(20)->get()
            ->map(fn (Referral $r) => [
                'code' => $r->rewardCoupon->code,
                'discount_type' => $r->rewardCoupon->discount_type,
                'value' => $r->rewardCoupon->value,
                'currency_code' => $r->rewardCoupon->currency_code,
                'valid_until' => $r->rewardCoupon->valid_until?->toIso8601String(),
                'used' => $r->rewardCoupon->redemptions_count > 0,
                'status' => $r->rewardCoupon->status,
            ])->all();

        return response()->json(['data' => [
            'code' => $code->code,
            'is_active' => $code->is_active,
            'counts' => [
                'pending' => (int) ($counts['pending'] ?? 0),
                'qualified' => (int) ($counts['qualified'] ?? 0),
                'rewarded' => (int) ($counts['rewarded'] ?? 0),
                'rejected' => (int) ($counts['rejected'] ?? 0),
            ],
            'rewards' => $rewards,
        ]]);
    }
}
