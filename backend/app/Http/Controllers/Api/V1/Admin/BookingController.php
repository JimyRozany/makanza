<?php

namespace App\Http\Controllers\Api\V1\Admin;

use App\Enums\BookingStatus;
use App\Http\Controllers\Controller;
use App\Http\Resources\BookingResource;
use App\Http\Resources\RentalResource;
use App\Models\Booking;
use App\Services\BookingService;
use App\Support\ApiResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class BookingController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        $request->validate([
            'filter.status' => ['nullable', Rule::enum(BookingStatus::class)],
            'filter.student_id' => ['nullable', 'integer'],
            'filter.property_id' => ['nullable', 'integer'],
            'filter.created_from' => ['nullable', 'date_format:Y-m-d'],
            'filter.created_to' => ['nullable', 'date_format:Y-m-d', 'after_or_equal:filter.created_from'],
        ]);
        $filter = (array) $request->query('filter', []);

        $bookings = Booking::query()
            ->with(['listing', 'tenant.studentProfile.university', 'tenant.studentProfile.faculty'])
            ->when($filter['status'] ?? null, fn ($query, $status) => $query->where('status', $status))
            ->when($filter['student_id'] ?? null, fn ($query, $id) => $query->where('tenant_id', $id))
            ->when($filter['property_id'] ?? null, fn ($query, $id) => $query->whereHas('listing.unit', fn ($unit) => $unit->where('property_id', $id)))
            ->when($filter['created_from'] ?? null, fn ($query, $date) => $query->whereDate('created_at', '>=', $date))
            ->when($filter['created_to'] ?? null, fn ($query, $date) => $query->whereDate('created_at', '<=', $date))
            ->orderByDesc('created_at')->orderByDesc('id')
            ->paginate(ApiResponse::perPage($request));

        return ApiResponse::paginated($bookings, BookingResource::class, $request);
    }

    public function show(Booking $booking): BookingResource
    {
        return new BookingResource($booking->load([
            'listing.unit.property', 'tenant.studentProfile.university', 'tenant.studentProfile.faculty',
            'histories', 'rental',
        ]));
    }

    public function accept(Request $request, Booking $booking, BookingService $service): BookingResource
    {
        $data = $request->validate(['note' => ['nullable', 'string', 'max:500']]);

        return new BookingResource($service->accept($booking, $request->user(), $data['note'] ?? null));
    }

    public function reject(Request $request, Booking $booking, BookingService $service): BookingResource
    {
        $data = $request->validate(['note' => ['nullable', 'string', 'max:500']]);

        return new BookingResource($service->reject($booking, $request->user(), $data['note'] ?? null));
    }

    public function cancel(Request $request, Booking $booking, BookingService $service): BookingResource
    {
        $data = $request->validate(['note' => ['nullable', 'string', 'max:500']]);

        return new BookingResource($service->cancel($booking, $request->user(), 'admin_cancelled', $data['note'] ?? null));
    }

    public function complete(Request $request, Booking $booking, BookingService $service): JsonResponse
    {
        $data = $request->validate([
            'start_date' => ['required', 'date_format:Y-m-d'],
            'end_date' => ['required', 'date_format:Y-m-d', 'after_or_equal:start_date'],
            'occupants_count' => ['nullable', 'integer', 'min:1', 'max:255'],
        ]);

        $rental = $service->complete($booking, $request->user(), $data);

        return (new RentalResource($rental->load(['listing', 'property', 'student', 'owner.landlordProfile', 'histories'])))
            ->response()->setStatusCode(201);
    }
}
