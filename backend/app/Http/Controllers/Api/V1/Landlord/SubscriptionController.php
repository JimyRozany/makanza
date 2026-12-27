<?php

namespace App\Http\Controllers\Api\V1\Landlord;

use App\Enums\SubscriptionRequestStatus;
use App\Http\Controllers\Controller;
use App\Http\Requests\Landlord\StoreSubscriptionRequest;
use App\Http\Resources\PlanResource;
use App\Http\Resources\SubscriptionRequestResource;
use App\Http\Resources\SubscriptionResource;
use App\Models\Plan;
use App\Models\SubscriptionRequest;
use App\Services\ListingFeatureService;
use App\Services\ListingQuota;
use App\Services\PlanResolver;
use App\Services\SubscriptionService;
use App\Support\ApiResponse;
use App\Support\PrivateFile;
use App\Support\SettingsRegistry;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Symfony\Component\HttpFoundation\StreamedResponse;

/** Stage R R5: the advertiser's plan, usage and subscription requests (D90, D92, D98). */
class SubscriptionController extends Controller
{
    public function show(Request $request, PlanResolver $plans, ListingQuota $quota, SettingsRegistry $settings, ListingFeatureService $features): JsonResponse
    {
        $user = $request->user();
        $current = $plans->current($user)?->load(['plan', 'nextPlan']);
        $plan = $current?->plan ?? $plans->defaultPlan();
        $pending = SubscriptionRequest::query()->where('user_id', $user->id)->where('status', SubscriptionRequestStatus::Pending->value)->with(['plan', 'coupon'])->first();

        return response()->json(['data' => [
            'plan' => $plan ? new PlanResource($plan) : null,
            'subscription' => $current ? new SubscriptionResource($current) : null,
            'usage' => ['active_listings' => $quota->usedSlots($user), 'limit' => $plan?->listings_limit],
            'featured_credits' => $plan?->featured_credits ?? 0,
            // Stage R R6 (D94): credits of the current cycle (an active paid plan only; lapse at the cycle end).
            'feature_credits' => $features->credits($user),
            'pending_request' => $pending ? new SubscriptionRequestResource($pending) : null,
            'payment_methods' => array_values($settings->value('subscription.payment_methods') ?? []),
            'cycle_days' => SubscriptionService::CYCLE_DAYS,
            'grace_days' => (int) ($settings->value('subscription.grace_days') ?? 3),
        ]]);
    }

    /** What a request for this plan would be: the server-derived kind and the amount to transfer (D98 proration). */
    public function quote(Request $request, SubscriptionService $service): JsonResponse
    {
        $data = $request->validate([
            'plan_id' => ['required', 'integer', Rule::exists('plans', 'id')->where(fn ($query) => $query->where('is_active', true)->where('price_amount', '>', 0))],
            'coupon_code' => ['nullable', 'string', 'max:40'],
        ]);
        $plan = Plan::query()->findOrFail($data['plan_id']);
        $quote = $service->price($request->user(), $plan, $data['coupon_code'] ?? null);
        $coupon = $quote['coupon'];

        return response()->json(['data' => [
            'plan' => new PlanResource($plan),
            'kind' => $quote['kind']->value,
            'amount' => ['amount' => $quote['amount'], 'currency' => $plan->currency_code],
            'gross_amount' => ['amount' => $quote['gross'], 'currency' => $plan->currency_code],
            'discount_amount' => ['amount' => $coupon['discount'] ?? '0.000', 'currency' => $plan->currency_code],
            'coupon' => $coupon === null ? null : [
                'code' => $coupon['coupon']->code, 'month_number' => $coupon['month'], 'applies_months' => $coupon['coupon']->applies_months,
                'carried' => trim((string) ($data['coupon_code'] ?? '')) === '',
            ],
        ]]);
    }

    public function requests(Request $request): JsonResponse
    {
        $page = SubscriptionRequest::query()->where('user_id', $request->user()->id)->with(['plan', 'coupon'])
            ->orderByDesc('id')->paginate(ApiResponse::perPage($request));

        return ApiResponse::paginated($page, SubscriptionRequestResource::class, $request);
    }

    public function store(StoreSubscriptionRequest $request, SubscriptionService $service): JsonResponse
    {
        $created = $service->createRequest($request->user(), $request->safe()->only(['plan_id', 'payment_method', 'payment_reference', 'coupon_code']), $request->file('receipt'));

        return (new SubscriptionRequestResource($created->load(['plan', 'coupon'])))->response()->setStatusCode(201);
    }

    public function cancel(Request $request, int $subscriptionRequest, SubscriptionService $service): SubscriptionRequestResource
    {
        return new SubscriptionRequestResource($service->cancel($this->own($request, $subscriptionRequest), $request->user())->load(['plan', 'coupon']));
    }

    public function receipt(Request $request, int $subscriptionRequest): StreamedResponse
    {
        return PrivateFile::receipt($this->own($request, $subscriptionRequest));
    }

    public function keepListing(Request $request, SubscriptionService $service): SubscriptionResource
    {
        $data = $request->validate(['listing_id' => ['required', 'integer', 'min:1']]);

        return new SubscriptionResource($service->keepListing($request->user(), (int) $data['listing_id'])->load(['plan', 'nextPlan']));
    }

    private function own(Request $request, int $id): SubscriptionRequest
    {
        return SubscriptionRequest::query()->where('user_id', $request->user()->id)->findOrFail($id);
    }
}
