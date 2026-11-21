<?php

namespace App\Http\Controllers\Api\V1\Landlord;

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
            'filter.status' => ['nullable', Rule::enum(RentPaymentStatus::class)],
            'filter.rental_id' => ['nullable', 'integer'],
        ]);
        $filter = (array) $request->query('filter', []);

        $payments = RentPayment::query()
            ->with('refunds')
            ->where('owner_id', $request->user()->id)
            ->when($filter['status'] ?? null, fn ($query, $status) => $query->where('status', $status))
            ->when($filter['rental_id'] ?? null, fn ($query, $id) => $query->where('rental_id', $id))
            ->orderBy('due_date')->orderBy('id')
            ->paginate(ApiResponse::perPage($request));

        return ApiResponse::paginated($payments, RentPaymentResource::class, $request);
    }

    public function show(RentPayment $landlordRentPayment): RentPaymentResource
    {
        return new RentPaymentResource($landlordRentPayment->load('refunds'));
    }

    public function confirm(Request $request, RentPayment $landlordRentPayment, RentPaymentService $service): RentPaymentResource
    {
        return new RentPaymentResource($service->confirm($landlordRentPayment, $request->user()));
    }

    public function rejectReport(Request $request, RentPayment $landlordRentPayment, RentPaymentService $service): RentPaymentResource
    {
        $data = $request->validate(['note' => ['required', 'string', 'max:500']]);

        return new RentPaymentResource($service->rejectReport($landlordRentPayment, $request->user(), $data['note']));
    }

    public function update(Request $request, RentPayment $landlordRentPayment, RentPaymentService $service): RentPaymentResource
    {
        $data = $request->validate([
            'due_date' => ['sometimes', 'date_format:Y-m-d'],
            'amount' => ['sometimes', 'regex:/^\d{1,11}(\.\d{1,3})?$/'],
            'note' => ['sometimes', 'nullable', 'string', 'max:500'],
        ]);

        return new RentPaymentResource($service->updateSchedule($landlordRentPayment, $request->user(), $data));
    }
}
