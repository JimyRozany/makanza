<?php

namespace App\Http\Controllers\Api\V1\Tenant;

use App\Http\Controllers\Controller;
use App\Http\Resources\CommissionResource;
use App\Services\CouponService;
use Illuminate\Http\Request;

/** Student applies a coupon to one of their `due` commissions (8.3, scenario 28). */
class CouponController extends Controller
{
    public function redeem(Request $request, CouponService $coupons): CommissionResource
    {
        $data = $request->validate([
            'code' => ['required', 'string', 'max:40'],
            'commission_id' => ['required', 'integer'],
        ]);

        return new CommissionResource($coupons->redeem($request->user(), $data['code'], (int) $data['commission_id'])->load('coupon:id,code'));
    }
}
