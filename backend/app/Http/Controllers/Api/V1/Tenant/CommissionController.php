<?php

namespace App\Http\Controllers\Api\V1\Tenant;

use App\Enums\CommissionStatus;
use App\Http\Controllers\Controller;
use App\Http\Resources\CommissionResource;
use App\Models\Commission;
use App\Support\ApiResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class CommissionController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        $request->validate([
            'filter.status' => ['nullable', Rule::enum(CommissionStatus::class)],
        ]);
        $filter = (array) $request->query('filter', []);

        $commissions = Commission::query()->with('coupon:id,code')
            ->where('payer_type', 'student')
            ->where('payer_id', $request->user()->id)
            ->when($filter['status'] ?? null, fn ($query, $status) => $query->where('status', $status))
            ->orderByDesc('created_at')->orderByDesc('id')
            ->paginate(ApiResponse::perPage($request));

        return ApiResponse::paginated($commissions, CommissionResource::class, $request);
    }
}
