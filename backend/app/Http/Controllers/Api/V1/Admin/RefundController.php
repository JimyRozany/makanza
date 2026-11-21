<?php

namespace App\Http\Controllers\Api\V1\Admin;

use App\Enums\RefundStatus;
use App\Http\Controllers\Controller;
use App\Http\Resources\RefundResource;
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
            ->when($filter['status'] ?? null, fn ($query, $status) => $query->where('status', $status))
            ->orderByDesc('created_at')->orderByDesc('id')
            ->paginate(ApiResponse::perPage($request));

        return ApiResponse::paginated($refunds, RefundResource::class, $request);
    }

    public function show(Refund $refund): RefundResource
    {
        return new RefundResource($refund);
    }

    public function approve(Request $request, Refund $refund, RefundService $service): RefundResource
    {
        $data = $request->validate(['note' => ['nullable', 'string', 'max:500']]);

        return new RefundResource($service->approve($refund, $request->user(), $data['note'] ?? null));
    }

    public function reject(Request $request, Refund $refund, RefundService $service): RefundResource
    {
        $data = $request->validate(['note' => ['required', 'string', 'max:500']]);

        return new RefundResource($service->reject($refund, $request->user(), $data['note']));
    }

    public function process(Request $request, Refund $refund, RefundService $service): RefundResource
    {
        $data = $request->validate(['reference' => ['nullable', 'string', 'max:100']]);

        return new RefundResource($service->process($refund, $request->user(), $data['reference'] ?? null));
    }
}
