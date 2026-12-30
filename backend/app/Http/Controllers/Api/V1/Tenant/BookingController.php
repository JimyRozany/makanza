<?php

namespace App\Http\Controllers\Api\V1\Tenant;

use App\Enums\BookingStatus;
use App\Exceptions\ApiException;
use App\Http\Controllers\Controller;
use App\Http\Resources\BookingResource;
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
            'sort' => ['nullable', 'in:created_at,-created_at,expires_at,-expires_at'],
        ]);
        $filter = (array) $request->query('filter', []);
        $sort = (string) $request->query('sort', '-created_at');
        $column = ltrim($sort, '-');

        $bookings = $request->user()->bookings()
            ->with(['listing.unit.property.landlord.landlordProfile', 'tenant.studentProfile.university', 'tenant.studentProfile.faculty'])
            ->when($filter['status'] ?? null, fn ($query, $status) => $query->where('status', $status))
            ->orderBy($column, str_starts_with($sort, '-') ? 'desc' : 'asc')
            ->orderByDesc('id')
            ->paginate(ApiResponse::perPage($request));

        return ApiResponse::paginated($bookings, BookingResource::class, $request);
    }

    public function show(Booking $tenantBooking): BookingResource
    {
        $booking = $tenantBooking->load([
            'listing.unit.property.landlord.landlordProfile', 'tenant.studentProfile.university', 'tenant.studentProfile.faculty',
            'histories', 'rental',
        ]);

        return new BookingResource($booking);
    }

    public function store(Request $request, BookingService $service): JsonResponse
    {
        $data = $request->validate([
            'listing_id' => ['required', 'integer', Rule::exists('rental_listings', 'id')],
            // Stage R D93: the room (per_room) or bed (per_bed) of the listing; refused on whole-unit listings.
            'place_id' => ['nullable', 'integer', 'min:1'],
            'message' => ['nullable', 'string', 'max:2000'],
            'desired_move_in' => ['nullable', 'date_format:Y-m-d', 'after_or_equal:today'],
            'occupants' => ['nullable', 'integer', 'min:1', 'max:255'],
            'stay_length_periods' => ['nullable', 'integer', 'min:1', 'max:65535'],
        ]);

        $booking = $service->create($request->user(), $data);

        return (new BookingResource($booking->load(['listing.unit.property.landlord.landlordProfile', 'tenant.studentProfile.university', 'tenant.studentProfile.faculty'])))
            ->response()->setStatusCode(201);
    }

    public function cancel(Request $request, Booking $tenantBooking, BookingService $service): BookingResource
    {
        $data = $request->validate(['reason' => ['nullable', 'string', 'max:500']]);

        if (! $tenantBooking->status->isActive()) {
            throw new ApiException('invalid_transition', 'This booking cannot be cancelled.', 422);
        }

        return new BookingResource($service->cancel($tenantBooking, $request->user(), 'student_cancelled', $data['reason'] ?? null));
    }
}
