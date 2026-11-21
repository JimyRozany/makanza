<?php

namespace App\Http\Controllers\Api\V1\Admin;

use App\Enums\RentPaymentStatus;
use App\Http\Controllers\Controller;
use App\Http\Resources\RentPaymentResource;
use App\Models\RentPayment;
use App\Services\RentPaymentService;
use App\Support\ApiResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

class RentPaymentController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        $request->validate([
            'filter.status' => ['nullable', Rule::enum(RentPaymentStatus::class)],
            'filter.collected_via_platform' => ['nullable', 'boolean'],
            'filter.student_id' => ['nullable', 'integer'],
            'filter.property_id' => ['nullable', 'integer'],
            'filter.due_from' => ['nullable', 'date_format:Y-m-d'],
            'filter.due_to' => ['nullable', 'date_format:Y-m-d', 'after_or_equal:filter.due_from'],
        ]);
        $filter = (array) $request->query('filter', []);

        $payments = RentPayment::query()
            ->with('refunds')
            ->when($filter['status'] ?? null, fn ($query, $status) => $query->where('status', $status))
            ->when(array_key_exists('collected_via_platform', $filter), fn ($query) => $query->where('collected_via_platform', (bool) $filter['collected_via_platform']))
            ->when($filter['student_id'] ?? null, fn ($query, $id) => $query->where('student_id', $id))
            ->when($filter['property_id'] ?? null, fn ($query, $id) => $query->whereHas('rental', fn ($rental) => $rental->where('property_id', $id)))
            ->when($filter['due_from'] ?? null, fn ($query, $date) => $query->whereDate('due_date', '>=', $date))
            ->when($filter['due_to'] ?? null, fn ($query, $date) => $query->whereDate('due_date', '<=', $date))
            ->orderBy('due_date')->orderBy('id')
            ->paginate(ApiResponse::perPage($request));

        return ApiResponse::paginated($payments, RentPaymentResource::class, $request);
    }

    public function show(RentPayment $rentPayment): RentPaymentResource
    {
        return new RentPaymentResource($rentPayment->load('refunds'));
    }

    public function summary(): JsonResponse
    {
        $rows = RentPayment::query()
            ->select(
                'currency_code',
                DB::raw("SUM(CASE WHEN status = 'paid' THEN amount ELSE 0 END) as paid"),
                DB::raw("SUM(CASE WHEN status IN ('due','overdue') THEN amount ELSE 0 END) as outstanding"),
                DB::raw("SUM(CASE WHEN status = 'overdue' THEN amount ELSE 0 END) as overdue"),
            )
            ->groupBy('currency_code')
            ->orderBy('currency_code')
            ->get();

        return response()->json(['data' => $rows->map(fn ($row): array => [
            'currency' => $row->currency_code,
            'paid' => (string) $row->paid,
            'outstanding' => (string) $row->outstanding,
            'overdue' => (string) $row->overdue,
        ])->values()]);
    }

    public function record(Request $request, RentPayment $rentPayment, RentPaymentService $service): RentPaymentResource
    {
        $data = $request->validate([
            'paid_at' => ['required', 'date'],
            'method' => ['required', 'string', 'max:30'],
            'reference' => ['nullable', 'string', 'max:100'],
            'note' => ['nullable', 'string', 'max:500'],
        ]);

        return new RentPaymentResource($service->recordByAdmin($rentPayment, $request->user(), $data));
    }

    public function markPlatformCollected(Request $request, RentPayment $rentPayment, RentPaymentService $service): RentPaymentResource
    {
        return new RentPaymentResource($service->markCollectedViaPlatform($rentPayment, $request->user()));
    }
}
