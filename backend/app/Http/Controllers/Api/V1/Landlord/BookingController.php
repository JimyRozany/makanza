<?php

namespace App\Http\Controllers\Api\V1\Landlord;

use App\Enums\BookingStatus;
use App\Exceptions\ApiException;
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
            'filter.listing_id' => ['nullable', 'integer'],
        ]);
        $filter = (array) $request->query('filter', []);

        $bookings = Booking::query()
            ->whereHas('listing.unit.property', fn ($query) => $query->where('landlord_id', $request->user()->id))
            ->with(['listing', 'tenant.studentProfile.university', 'tenant.studentProfile.faculty'])
            ->when($filter['status'] ?? null, fn ($query, $status) => $query->where('status', $status))
            ->when($filter['listing_id'] ?? null, fn ($query, $id) => $query->where('rental_listing_id', $id))
            ->orderByDesc('created_at')->orderByDesc('id')
            ->paginate(ApiResponse::perPage($request));

        return ApiResponse::paginated($bookings, BookingResource::class, $request);
    }

    public function show(Booking $landlordBooking): BookingResource
    {
        return new BookingResource($landlordBooking->load([
            'listing.unit.property', 'tenant.studentProfile.university', 'tenant.studentProfile.faculty',
            'histories', 'rental',
        ]));
    }

    public function accept(Request $request, Booking $landlordBooking, BookingService $service): BookingResource
    {
        $data = $request->validate(['note' => ['nullable', 'string', 'max:500']]);

        return new BookingResource($service->accept($landlordBooking, $request->user(), $data['note'] ?? null));
    }

    public function reject(Request $request, Booking $landlordBooking, BookingService $service): BookingResource
    {
        $data = $request->validate(['note' => ['nullable', 'string', 'max:500']]);

        return new BookingResource($service->reject($landlordBooking, $request->user(), $data['note'] ?? null));
    }

    public function cancel(Request $request, Booking $landlordBooking, BookingService $service): BookingResource
    {
        $data = $request->validate(['note' => ['nullable', 'string', 'max:500']]);

        if ($landlordBooking->status !== BookingStatus::Accepted) {
            throw new ApiException('invalid_transition', 'Only an accepted booking can be cancelled by the owner.', 422);
        }

        return new BookingResource($service->cancel($landlordBooking, $request->user(), 'owner_cancelled', $data['note'] ?? null));
    }

    public function complete(Request $request, Booking $landlordBooking, BookingService $service): JsonResponse
    {
        $data = $request->validate([
            'start_date' => ['required', 'date_format:Y-m-d'],
            'end_date' => ['required', 'date_format:Y-m-d', 'after_or_equal:start_date'],
            'occupants_count' => ['nullable', 'integer', 'min:1', 'max:255'],
        ]);

        $rental = $service->complete($landlordBooking, $request->user(), $data);

        return (new RentalResource($rental->load(['listing', 'property', 'student', 'owner.landlordProfile', 'histories'])))
            ->response()->setStatusCode(201);
    }
}
