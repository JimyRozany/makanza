<?php

namespace App\Http\Controllers\Api\V1\Admin;

use App\Http\Controllers\Controller;
use App\Http\Resources\SubscriptionResource;
use App\Models\Subscription;
use App\Support\ApiResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/** Stage R R5: every subscription cycle (`subscriptions.view_all`). Free advertisers have none. */
class SubscriptionController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        $request->validate([
            'filter.status' => ['nullable', Rule::in(['active', 'grace', 'ended'])],
            'filter.plan_id' => ['nullable', 'integer'],
            'filter.user_id' => ['nullable', 'integer'],
        ]);
        $filter = (array) $request->query('filter', []);
        $page = Subscription::query()->with(['plan', 'nextPlan', 'user'])
            ->when($filter['status'] ?? null, fn ($q, $v) => $q->where('status', $v))
            ->when($filter['plan_id'] ?? null, fn ($q, $v) => $q->where('plan_id', $v))
            ->when($filter['user_id'] ?? null, fn ($q, $v) => $q->where('user_id', $v))
            ->orderByRaw("CASE status WHEN 'active' THEN 0 WHEN 'grace' THEN 1 ELSE 2 END")->orderBy('ends_at')->orderBy('id')
            ->paginate(ApiResponse::perPage($request));

        return ApiResponse::paginated($page, SubscriptionResource::class, $request);
    }
}
