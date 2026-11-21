<?php

namespace App\Http\Controllers\Api\V1\Tenant;

use App\Enums\RentalStatus;
use App\Exceptions\ApiException;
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
        ]);
        $filter = (array) $request->query('filter', []);

        $rentals = $request->user()->rentals()
            ->with(['listing', 'property', 'student', 'owner.landlordProfile'])
            ->when($filter['status'] ?? null, fn ($query, $status) => $query->where('status', $status))
            ->orderByDesc('start_date')->orderByDesc('id')
            ->paginate(ApiResponse::perPage($request));

        return ApiResponse::paginated($rentals, RentalResource::class, $request);
    }

    public function show(Rental $tenantRental): RentalResource
    {
        return new RentalResource($tenantRental->load([
            'listing', 'property', 'student', 'owner.landlordProfile', 'histories',
        ]));
    }

    public function cancel(Request $request, Rental $tenantRental, RentalService $service): RentalResource
    {
        $data = $request->validate([
            'reason_code' => ['required', 'string', 'max:30'],
            'note' => ['nullable', 'string', 'max:500'],
        ]);

        if ($tenantRental->status !== RentalStatus::Upcoming) {
            throw new ApiException('invalid_transition', 'Only an upcoming rental can be cancelled.', 422);
        }

        return new RentalResource($service->cancel($tenantRental, $request->user(), $data['reason_code'], $data['note'] ?? null));
    }
}
