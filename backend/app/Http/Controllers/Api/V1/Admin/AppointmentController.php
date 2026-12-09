<?php

namespace App\Http\Controllers\Api\V1\Admin;

use App\Enums\AppointmentStatus;
use App\Http\Controllers\Controller;
use App\Http\Resources\AppointmentResource;
use App\Models\ViewingAppointment;
use App\Support\ApiResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/**
 * Read-only admin view of viewing appointments (D81). Admins do not change appointments.
 */
class AppointmentController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        $request->validate([
            'filter.status' => ['nullable', Rule::enum(AppointmentStatus::class)],
            'filter.student_id' => ['nullable', 'integer'],
            'filter.property_id' => ['nullable', 'integer'],
            'filter.starts_from' => ['nullable', 'date_format:Y-m-d'],
            'filter.starts_to' => ['nullable', 'date_format:Y-m-d', 'after_or_equal:filter.starts_from'],
        ]);
        $filter = (array) $request->query('filter', []);

        $appointments = ViewingAppointment::query()
            ->with(['listing', 'tenant'])
            ->when($filter['status'] ?? null, fn ($query, $status) => $query->where('status', $status))
            ->when($filter['student_id'] ?? null, fn ($query, $id) => $query->where('tenant_id', $id))
            ->when($filter['property_id'] ?? null, fn ($query, $id) => $query->whereHas('listing.unit', fn ($unit) => $unit->where('property_id', $id)))
            ->when($filter['starts_from'] ?? null, fn ($query, $date) => $query->whereDate('starts_at', '>=', $date))
            ->when($filter['starts_to'] ?? null, fn ($query, $date) => $query->whereDate('starts_at', '<=', $date))
            ->orderByDesc('starts_at')->orderByDesc('id')
            ->paginate(ApiResponse::perPage($request));

        return ApiResponse::paginated($appointments, AppointmentResource::class, $request);
    }

    public function show(ViewingAppointment $appointment): AppointmentResource
    {
        return new AppointmentResource($appointment->load(['listing', 'tenant']));
    }
}
