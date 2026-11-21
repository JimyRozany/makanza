<?php

namespace App\Http\Controllers\Api\V1\Tenant;

use App\Enums\RentPaymentStatus;
use App\Http\Controllers\Controller;
use App\Http\Resources\RentPaymentResource;
use App\Models\RentPayment;
use App\Services\RentPaymentService;
use App\Support\ApiResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class RentPaymentController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        $request->validate([
            'filter.rental_id' => ['nullable', 'integer'],
            'filter.status' => ['nullable', Rule::enum(RentPaymentStatus::class)],
            'filter.due_from' => ['nullable', 'date_format:Y-m-d'],
            'filter.due_to' => ['nullable', 'date_format:Y-m-d', 'after_or_equal:filter.due_from'],
        ]);
        $filter = (array) $request->query('filter', []);

        $payments = RentPayment::query()
            ->with('refunds')
            ->where('student_id', $request->user()->id)
            ->when($filter['rental_id'] ?? null, fn ($query, $id) => $query->where('rental_id', $id))
            ->when($filter['status'] ?? null, fn ($query, $status) => $query->where('status', $status))
            ->when($filter['due_from'] ?? null, fn ($query, $date) => $query->whereDate('due_date', '>=', $date))
            ->when($filter['due_to'] ?? null, fn ($query, $date) => $query->whereDate('due_date', '<=', $date))
            ->orderBy('due_date')->orderBy('id')
            ->paginate(ApiResponse::perPage($request));

        return ApiResponse::paginated($payments, RentPaymentResource::class, $request);
    }

    public function show(RentPayment $tenantRentPayment): RentPaymentResource
    {
        return new RentPaymentResource($tenantRentPayment->load('refunds'));
    }

    public function reportPaid(Request $request, RentPayment $tenantRentPayment, RentPaymentService $service): RentPaymentResource
    {
        $data = $request->validate([
            'paid_at' => ['nullable', 'date'],
            'method' => ['nullable', 'string', 'max:30'],
            'reference' => ['nullable', 'string', 'max:100'],
        ]);

        return new RentPaymentResource($service->reportPaid($tenantRentPayment, $request->user(), $data));
    }
}
