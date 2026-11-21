<?php

namespace App\Http\Controllers\Api\V1\Admin;

use App\Enums\RentalStatus;
use App\Http\Controllers\Controller;
use App\Http\Resources\RentalResource;
use App\Models\Rental;
use App\Services\RentalService;
use App\Support\ApiResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class RentalController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        $request->validate([
            'filter.status' => ['nullable', Rule::enum(RentalStatus::class)],
            'filter.student_id' => ['nullable', 'integer'],
            'filter.owner_id' => ['nullable', 'integer'],
            'filter.property_id' => ['nullable', 'integer'],
            'filter.period_from' => ['nullable', 'date_format:Y-m-d'],
            'filter.period_to' => ['nullable', 'date_format:Y-m-d', 'after_or_equal:filter.period_from'],
        ]);
        $filter = (array) $request->query('filter', []);

        $rentals = Rental::query()
            ->with(['listing', 'property', 'student', 'owner.landlordProfile'])
            ->when($filter['status'] ?? null, fn ($query, $status) => $query->where('status', $status))
            ->when($filter['student_id'] ?? null, fn ($query, $id) => $query->where('student_id', $id))
            ->when($filter['owner_id'] ?? null, fn ($query, $id) => $query->where('owner_id', $id))
            ->when($filter['property_id'] ?? null, fn ($query, $id) => $query->where('property_id', $id))
            ->when($filter['period_from'] ?? null, fn ($query, $date) => $query->whereDate('start_date', '>=', $date))
            ->when($filter['period_to'] ?? null, fn ($query, $date) => $query->whereDate('end_date', '<=', $date))
            ->orderByDesc('start_date')->orderByDesc('id')
            ->paginate(ApiResponse::perPage($request));

        return ApiResponse::paginated($rentals, RentalResource::class, $request);
    }

    public function show(Rental $rental): RentalResource
    {
        return new RentalResource($rental->load([
            'listing', 'property', 'student', 'owner.landlordProfile', 'histories',
        ]));
    }

    public function end(Request $request, Rental $rental, RentalService $service): RentalResource
    {
        return new RentalResource($service->end($rental, $request->user()));
    }

    public function cancel(Request $request, Rental $rental, RentalService $service): RentalResource
    {
        $data = $request->validate([
            'reason_code' => ['required', 'string', 'max:30'],
            'note' => ['nullable', 'string', 'max:500'],
        ]);

        return new RentalResource($service->cancel($rental, $request->user(), $data['reason_code'], $data['note'] ?? null));
    }
}
