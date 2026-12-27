<?php

namespace App\Http\Controllers\Api\V1\Admin;

use App\Http\Controllers\Controller;
use App\Http\Resources\SubscriptionRequestResource;
use App\Models\SubscriptionRequest;
use App\Services\AuditLogger;
use App\Services\SubscriptionService;
use App\Support\ApiResponse;
use App\Support\PrivateFile;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Symfony\Component\HttpFoundation\StreamedResponse;

/** Stage R R5 (D90): the manual payment queue. View: `subscriptions.view_all`; decide: `subscriptions.review`. */
class SubscriptionRequestController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        $request->validate([
            'filter.status' => ['nullable', Rule::in(['pending', 'approved', 'rejected', 'cancelled'])],
            'filter.kind' => ['nullable', Rule::in(['new', 'renewal', 'upgrade', 'downgrade'])],
            'filter.user_id' => ['nullable', 'integer'],
            'filter.plan_id' => ['nullable', 'integer'],
        ]);
        $filter = (array) $request->query('filter', []);
        $page = SubscriptionRequest::query()->with(['plan', 'user', 'reviewer', 'coupon'])
            ->when($filter['status'] ?? null, fn ($q, $v) => $q->where('status', $v))
            ->when($filter['kind'] ?? null, fn ($q, $v) => $q->where('kind', $v))
            ->when($filter['user_id'] ?? null, fn ($q, $v) => $q->where('user_id', $v))
            ->when($filter['plan_id'] ?? null, fn ($q, $v) => $q->where('plan_id', $v))
            ->orderByRaw("CASE WHEN status = 'pending' THEN 0 ELSE 1 END")->orderBy('created_at')->orderBy('id')
            ->paginate(ApiResponse::perPage($request));

        return ApiResponse::paginated($page, SubscriptionRequestResource::class, $request);
    }

    public function show(SubscriptionRequest $subscriptionRequest): SubscriptionRequestResource
    {
        return new SubscriptionRequestResource($subscriptionRequest->load(['plan', 'user', 'reviewer', 'coupon']));
    }

    public function approve(Request $request, SubscriptionRequest $subscriptionRequest, SubscriptionService $service): SubscriptionRequestResource
    {
        return new SubscriptionRequestResource($service->approve($subscriptionRequest, $request->user())->load(['plan', 'user', 'reviewer', 'coupon']));
    }

    public function reject(Request $request, SubscriptionRequest $subscriptionRequest, SubscriptionService $service): SubscriptionRequestResource
    {
        $data = $request->validate(['reason' => ['required', 'string', 'max:500']]);

        return new SubscriptionRequestResource($service->reject($subscriptionRequest, $request->user(), $data['reason'])->load(['plan', 'user', 'reviewer', 'coupon']));
    }

    public function receipt(Request $request, SubscriptionRequest $subscriptionRequest, AuditLogger $audit): StreamedResponse
    {
        $audit->record('subscription_request.receipt_downloaded', $subscriptionRequest, null, ['id' => $subscriptionRequest->id], $request->user());

        return PrivateFile::receipt($subscriptionRequest);
    }
}
