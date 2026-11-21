<?php

namespace App\Http\Controllers\Api\V1\Landlord;

use App\Enums\AppointmentStatus;
use App\Http\Controllers\Controller;
use App\Http\Resources\AppointmentResource;
use App\Models\ViewingAppointment;
use App\Services\AppointmentService;
use App\Support\ApiResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class AppointmentController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        $request->validate([
            'filter.status' => ['nullable', Rule::enum(AppointmentStatus::class)],
        ]);
        $filter = (array) $request->query('filter', []);

        $appointments = ViewingAppointment::query()
            ->whereHas('listing.unit.property', fn ($query) => $query->where('landlord_id', $request->user()->id))
            ->with(['listing', 'tenant'])
            ->when($filter['status'] ?? null, fn ($query, $status) => $query->where('status', $status))
            ->orderBy('starts_at')->orderBy('id')
            ->paginate(ApiResponse::perPage($request));

        return ApiResponse::paginated($appointments, AppointmentResource::class, $request);
    }

    public function store(Request $request, AppointmentService $service): JsonResponse
    {
        $data = $request->validate([
            'listing_id' => ['required', 'integer', Rule::exists('rental_listings', 'id')],
            'booking_id' => ['nullable', 'integer', Rule::exists('bookings', 'id')],
            'tenant_id' => ['nullable', 'integer', Rule::exists('users', 'id')],
            'starts_at' => ['required', 'date'],
            'ends_at' => ['required', 'date', 'after:starts_at'],
            'timezone' => ['nullable', 'timezone'],
            'note' => ['nullable', 'string', 'max:500'],
        ]);

        // Owner route: only listings on the caller's own properties (404 otherwise, no existence leak).
        $ownsListing = \App\Models\RentalListing::query()->whereKey($data['listing_id'])
            ->whereHas('unit.property', fn ($q) => $q->where('landlord_id', $request->user()->id))->exists();
        abort_unless($ownsListing, 404);

        $appointment = $service->propose($request->user(), $data);

        return (new AppointmentResource($appointment->load(['listing', 'tenant'])))->response()->setStatusCode(201);
    }

    public function confirm(Request $request, ViewingAppointment $landlordAppointment, AppointmentService $service): AppointmentResource
    {
        return new AppointmentResource($service->confirm($landlordAppointment, $request->user()));
    }

    public function cancel(Request $request, ViewingAppointment $landlordAppointment, AppointmentService $service): AppointmentResource
    {
        $data = $request->validate(['reason' => ['nullable', 'string', 'max:500']]);

        return new AppointmentResource($service->cancel($landlordAppointment, $request->user(), $data['reason'] ?? null));
    }

    public function complete(Request $request, ViewingAppointment $landlordAppointment, AppointmentService $service): AppointmentResource
    {
        return new AppointmentResource($service->complete($landlordAppointment, $request->user()));
    }

    public function noShow(Request $request, ViewingAppointment $landlordAppointment, AppointmentService $service): AppointmentResource
    {
        return new AppointmentResource($service->markNoShow($landlordAppointment, $request->user()));
    }
}
