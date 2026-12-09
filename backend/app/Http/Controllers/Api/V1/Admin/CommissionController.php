<?php

namespace App\Http\Controllers\Api\V1\Admin;

use App\Enums\CommissionStatus;
use App\Http\Controllers\Controller;
use App\Http\Resources\CommissionResource;
use App\Models\Commission;
use App\Services\CommissionService;
use App\Support\ApiResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

class CommissionController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        $request->validate([
            'filter.status' => ['nullable', Rule::enum(CommissionStatus::class)],
            'filter.payer_type' => ['nullable', 'in:student,owner'],
        ]);
        $filter = (array) $request->query('filter', []);

        $commissions = Commission::query()->with('coupon:id,code')
            ->when($filter['status'] ?? null, fn ($query, $status) => $query->where('status', $status))
            ->when($filter['payer_type'] ?? null, fn ($query, $type) => $query->where('payer_type', $type))
            ->orderByDesc('created_at')->orderByDesc('id')
            ->paginate(ApiResponse::perPage($request));

        return ApiResponse::paginated($commissions, CommissionResource::class, $request);
    }

    public function show(Commission $commission): CommissionResource
    {
        return new CommissionResource($commission);
    }

    public function summary(): JsonResponse
    {
        $rows = Commission::query()
            ->select(
                'currency_code',
                'status',
                DB::raw('COUNT(*) as total'),
                DB::raw('SUM(amount) as amount'),
            )
            ->groupBy('currency_code', 'status')
            ->orderBy('currency_code')
            ->get();

        return response()->json(['data' => $rows->map(fn ($row): array => [
            'currency' => $row->currency_code,
            'status' => $row->status,
            'count' => (int) $row->total,
            'amount' => (string) $row->amount,
        ])->values()]);
    }

    public function collect(Request $request, Commission $commission, CommissionService $service): CommissionResource
    {
        $data = $request->validate(['note' => ['nullable', 'string', 'max:500']]);

        return new CommissionResource($service->collect($commission, $request->user(), $data['note'] ?? null));
    }

    public function waive(Request $request, Commission $commission, CommissionService $service): CommissionResource
    {
        $data = $request->validate(['reason' => ['required', 'string', 'max:500']]);

        return new CommissionResource($service->waive($commission, $request->user(), $data['reason']));
    }

    public function update(Request $request, Commission $commission, CommissionService $service): CommissionResource
    {
        $data = $request->validate([
            'amount' => ['required', 'regex:/^\d{1,11}(\.\d{1,3})?$/'],
            'note' => ['nullable', 'string', 'max:500'],
        ]);

        return new CommissionResource($service->correctAmount($commission, $request->user(), $data));
    }
}
