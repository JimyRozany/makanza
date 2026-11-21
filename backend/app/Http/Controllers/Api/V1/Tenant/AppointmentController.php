<?php

namespace App\Http\Controllers\Api\V1\Tenant;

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

        $appointments = $request->user()->viewingAppointments()
            ->with(['listing', 'tenant'])
            ->when($filter['status'] ?? null, fn ($query, $status) => $query->where('status', $status))
            ->orderByDesc('starts_at')->orderByDesc('id')
            ->paginate(ApiResponse::perPage($request));

        return ApiResponse::paginated($appointments, AppointmentResource::class, $request);
    }

    public function show(ViewingAppointment $tenantAppointment): AppointmentResource
    {
        return new AppointmentResource($tenantAppointment->load(['listing', 'tenant']));
    }

    public function store(Request $request, AppointmentService $service): JsonResponse
    {
        $data = $this->validated($request);
        $appointment = $service->propose($request->user(), $data);

        return (new AppointmentResource($appointment->load(['listing', 'tenant'])))->response()->setStatusCode(201);
    }

    public function confirm(Request $request, ViewingAppointment $tenantAppointment, AppointmentService $service): AppointmentResource
    {
        return new AppointmentResource($service->confirm($tenantAppointment, $request->user()));
    }

    public function cancel(Request $request, ViewingAppointment $tenantAppointment, AppointmentService $service): AppointmentResource
    {
        $data = $request->validate(['reason' => ['nullable', 'string', 'max:500']]);

        return new AppointmentResource($service->cancel($tenantAppointment, $request->user(), $data['reason'] ?? null));
    }

    /** @return array<string, mixed> */
    private function validated(Request $request): array
    {
        return $request->validate([
            'listing_id' => ['required', 'integer', Rule::exists('rental_listings', 'id')],
            'booking_id' => ['nullable', 'integer', Rule::exists('bookings', 'id')],
            'starts_at' => ['required', 'date'],
            'ends_at' => ['required', 'date', 'after:starts_at'],
            'timezone' => ['nullable', 'timezone'],
            'note' => ['nullable', 'string', 'max:500'],
        ]);
    }
}
