<?php

namespace App\Http\Controllers\Api\V1\Tenant;

use App\Enums\RefundStatus;
use App\Http\Controllers\Controller;
use App\Http\Resources\RefundResource;
use App\Models\RentPayment;
use App\Models\Refund;
use App\Services\RefundService;
use App\Support\ApiResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class RefundController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        $request->validate([
            'filter.status' => ['nullable', Rule::enum(RefundStatus::class)],
        ]);
        $filter = (array) $request->query('filter', []);

        $refunds = Refund::query()
            ->where('requested_by', $request->user()->id)
            ->when($filter['status'] ?? null, fn ($query, $status) => $query->where('status', $status))
            ->orderByDesc('created_at')->orderByDesc('id')
            ->paginate(ApiResponse::perPage($request));

        return ApiResponse::paginated($refunds, RefundResource::class, $request);
    }

    public function store(Request $request, RentPayment $tenantRentPayment, RefundService $service): JsonResponse
    {
        $data = $request->validate([
            'amount' => ['required', 'regex:/^\d{1,11}(\.\d{1,3})?$/'],
            'reason' => ['required', 'string', 'max:500'],
        ]);

        $refund = $service->request($tenantRentPayment, $request->user(), $data);

        return (new RefundResource($refund))->response()->setStatusCode(201);
    }
}
