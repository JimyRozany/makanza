<?php

namespace App\Http\Controllers\Api\V1\Admin;

use App\Exceptions\ApiException;
use App\Http\Controllers\Controller;
use App\Http\Resources\Admin\CouponResource;
use App\Models\Campaign;
use App\Models\Coupon;
use App\Services\AuditLogger;
use App\Services\CouponService;
use App\Support\ApiResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/**
 * Coupons (8.3, #42): `coupons.manage`. Stage R D91: the target is always the subscription price; `applies_months`
 * monthly payments are discounted per redemption; a coupon may not make the price zero (percent < 100). Terms are
 * locked once redeemed; referral reward coupons (8.4) can only be disabled.
 */
class CouponController extends Controller
{
    private const LOCKED_AFTER_USE = ['code', 'discount_type', 'value', 'currency_code', 'applies_months'];

    public function __construct(private AuditLogger $audit) {}

    public function index(Request $request): JsonResponse
    {
        $request->validate([
            'filter.status' => ['nullable', Rule::in(['active', 'disabled'])],
            'filter.source' => ['nullable', Rule::in(['manual', 'referral'])],
            'filter.q' => ['nullable', 'string', 'max:40'],
        ]);
        $page = Coupon::query()->with(['campaign:id,name,status', 'issuedTo:id,name'])
            ->when($request->input('filter.status'), fn ($q, $v) => $q->where('status', $v))
            ->when($request->input('filter.source'), fn ($q, $v) => $q->where('source', $v))
            ->when($request->input('filter.q'), fn ($q, $v) => $q->where('code', 'like', '%'.addcslashes(mb_strtoupper($v), '%_\\').'%'))
            ->orderByDesc('id')->paginate(ApiResponse::perPage($request));

        return ApiResponse::paginated($page, CouponResource::class, $request);
    }

    public function show(Coupon $coupon): CouponResource
    {
        return new CouponResource($coupon->load([
            'campaign:id,name,status', 'issuedTo:id,name',
            'redemptions' => fn ($q) => $q->with('user:id,name')->latest('id')->limit(20),
        ]));
    }

    public function store(Request $request): JsonResponse
    {
        $coupon = new Coupon($this->validated($request, null));
        $coupon->forceFill(['status' => 'active', 'source' => 'manual', 'target' => 'subscription', 'created_by' => $request->user()->id])->save();
        $this->audit->recordCreated('coupon.created', $coupon, $request->user());

        return $this->show($coupon->refresh())->response()->setStatusCode(201);
    }

    public function update(Request $request, Coupon $coupon): CouponResource
    {
        if ($coupon->source === 'referral') {
            throw new ApiException('coupon_locked', 'Referral reward coupons can only be disabled.', 422);
        }
        $data = $this->validated($request, $coupon);
        if ($coupon->redemptions_count > 0) {
            foreach (self::LOCKED_AFTER_USE as $field) {
                if (array_key_exists($field, $data) && (string) $data[$field] !== (string) $coupon->{$field}) {
                    throw new ApiException('coupon_locked', 'Code and discount cannot change after the coupon was used.', 422);
                }
            }
        }
        $old = $coupon->attributesToArray();
        $coupon->fill($data)->save();
        $this->audit->recordUpdated('coupon.updated', $coupon, $old, $request->user());

        return $this->show($coupon);
    }

    public function disable(Request $request, Coupon $coupon): CouponResource
    {
        if ($coupon->status !== 'disabled') {
            $coupon->forceFill(['status' => 'disabled'])->save();
            $this->audit->record('coupon.disabled', $coupon, ['status' => 'active'], ['status' => 'disabled'], $request->user());
        }

        return $this->show($coupon);
    }

    /** @return array<string, mixed> */
    private function validated(Request $request, ?Coupon $coupon): array
    {
        $req = $coupon === null ? 'required' : 'sometimes';
        if ($request->has('code')) {
            $request->merge(['code' => mb_strtoupper(trim((string) $request->input('code')))]);
        }
        $data = $request->validate([
            'code' => [$req, 'string', 'regex:/^[A-Z0-9_-]{3,40}$/', Rule::unique('coupons', 'code')->ignore($coupon?->id)],
            'discount_type' => [$req, Rule::in(['fixed', 'percent'])],
            'value' => [$req, 'numeric', 'gt:0', 'max:99999999999'],
            'currency_code' => ['sometimes', 'nullable', 'string', 'size:3', 'exists:currencies,code'],
            'campaign_id' => ['sometimes', 'nullable', 'integer', 'exists:campaigns,id'],
            'max_redemptions' => ['sometimes', 'nullable', 'integer', 'min:1'],
            'per_user_limit' => ['sometimes', 'nullable', 'integer', 'min:1', 'max:1000'],
            'applies_months' => ['sometimes', 'integer', 'min:1', 'max:'.CouponService::MAX_APPLIES_MONTHS],
            'valid_from' => ['sometimes', 'nullable', 'date'],
            'valid_until' => ['sometimes', 'nullable', 'date'],
        ]);
        $type = $data['discount_type'] ?? $coupon?->discount_type;
        $value = (float) ($data['value'] ?? $coupon?->value);
        $currency = array_key_exists('currency_code', $data) ? $data['currency_code'] : $coupon?->currency_code;
        $errors = [];
        if ($type === 'percent') {
            if ($value >= 100) {
                $errors['value'] = __('A percentage must be under 100: a coupon cannot make the subscription free.');
            }
            $data['currency_code'] = null;
        } elseif ($currency === null) {
            $errors['currency_code'] = __('A fixed discount needs a currency.');
        }
        $from = array_key_exists('valid_from', $data) ? $data['valid_from'] : $coupon?->valid_from;
        $until = array_key_exists('valid_until', $data) ? $data['valid_until'] : $coupon?->valid_until;
        if ($from !== null && $until !== null && strtotime((string) $until) <= strtotime((string) $from)) {
            $errors['valid_until'] = __('The end must be after the start.');
        }
        if (! empty($data['campaign_id'])) {
            $campaign = Campaign::query()->find($data['campaign_id']);
            if ($campaign->type !== 'discount' || ! $campaign->isEditable()) {
                $errors['campaign_id'] = __('Pick a discount campaign that has not finished.');
            }
        }
        if ($errors !== []) {
            throw ValidationException::withMessages(array_map(fn ($m) => [$m], $errors));
        }

        return $data;
    }
}
