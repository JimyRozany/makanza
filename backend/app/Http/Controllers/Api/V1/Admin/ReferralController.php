<?php

namespace App\Http\Controllers\Api\V1\Admin;

use App\Http\Controllers\Controller;
use App\Http\Resources\Admin\ReferralResource;
use App\Models\Referral;
use App\Support\ApiResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/** Referrals (8.4): read-only for `referrals.view`. */
class ReferralController extends Controller
{
    private const WITH = ['referrer:id,name,email', 'referred:id,name,email', 'code:id,code', 'rewardCoupon:id,code,redemptions_count,status'];

    public function index(Request $request): JsonResponse
    {
        $request->validate([
            'filter.status' => ['nullable', Rule::in(['pending', 'qualified', 'rewarded', 'rejected'])],
            'filter.q' => ['nullable', 'string', 'max:100'],
        ]);
        $page = Referral::query()->with(self::WITH)
            ->when($request->input('filter.status'), fn ($q, $v) => $q->where('status', $v))
            ->when($request->input('filter.q'), function ($q, $v) {
                $like = '%'.addcslashes($v, '%_\\').'%';
                $q->where(fn ($w) => $w->whereHas('referrer', fn ($u) => $u->where('name', 'like', $like)->orWhere('email', 'like', $like))
                    ->orWhereHas('referred', fn ($u) => $u->where('name', 'like', $like)->orWhere('email', 'like', $like)));
            })
            ->orderByDesc('id')->paginate(ApiResponse::perPage($request));

        return ApiResponse::paginated($page, ReferralResource::class, $request);
    }

    public function show(Referral $referral): ReferralResource
    {
        return new ReferralResource($referral->load(self::WITH));
    }
}
