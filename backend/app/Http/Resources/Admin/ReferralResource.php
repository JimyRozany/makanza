<?php

namespace App\Http\Resources\Admin;

use App\Models\Referral;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** @mixin Referral */
class ReferralResource extends JsonResource
{
    /** @return array<string, mixed> */
    public function toArray(Request $request): array
    {
        $person = fn ($u) => $u ? ['id' => $u->id, 'name' => $u->name, 'email' => $u->email] : null;

        return [
            'id' => $this->id,
            'status' => $this->status,
            'code' => $this->code?->code,
            'referrer' => $person($this->referrer),
            'referred' => $person($this->referred),
            'qualified_at' => $this->qualified_at?->toIso8601String(),
            'qualifying_rental_id' => $this->qualifying_rental_id,
            'reward_coupon' => $this->rewardCoupon ? ['id' => $this->rewardCoupon->id, 'code' => $this->rewardCoupon->code, 'used' => $this->rewardCoupon->redemptions_count > 0, 'status' => $this->rewardCoupon->status] : null,
            'rejection_reason' => $this->rejection_reason,
            'created_at' => $this->created_at?->toIso8601String(),
        ];
    }
}
