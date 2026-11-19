<?php

namespace App\Http\Controllers\Api\V1\Admin;

use App\Enums\LocationType;
use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\SaveLocationRequest;
use App\Http\Resources\Admin\LocationResource;
use App\Models\Location;
use App\Services\AuditLogger;
use App\Support\ApiResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/** Permission `locations.manage` (route middleware). No delete: deactivate with is_active=false. */
class LocationController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        $request->validate([
            'filter.type' => ['nullable', Rule::enum(LocationType::class)],
            'filter.parent_id' => ['nullable', 'regex:/^(\d+|root)$/'],
            'filter.is_active' => ['nullable', 'boolean'],
            'filter.q' => ['nullable', 'string', 'max:100'],
        ]);
        $filter = (array) $request->query('filter', []);

        $locations = Location::query()
            ->when($filter['type'] ?? null, fn ($q, $v) => $q->where('type', $v))
            ->when($filter['parent_id'] ?? null, fn ($q, $v) => $v === 'root' ? $q->whereNull('parent_id') : $q->where('parent_id', (int) $v))
            ->when(isset($filter['is_active']), fn ($q) => $q->where('is_active', filter_var($filter['is_active'], FILTER_VALIDATE_BOOLEAN)))
            ->when($filter['q'] ?? null, fn ($q, $v) => $q->where('name', 'like', '%'.addcslashes($v, '%_\\').'%'))
            ->orderBy('name')->orderBy('id')
            ->paginate(ApiResponse::perPage($request, 50, 200));

        return ApiResponse::paginated($locations, LocationResource::class, $request);
    }

    public function show(Location $location): LocationResource
    {
        return new LocationResource($location);
    }

    public function store(SaveLocationRequest $request, AuditLogger $auditLogger): JsonResponse
    {
        $location = Location::create($request->validated());
        $auditLogger->recordCreated('location.created', $location, $request->user());

        return (new LocationResource($location->refresh()))->response()->setStatusCode(201);
    }

    public function update(SaveLocationRequest $request, Location $location, AuditLogger $auditLogger): LocationResource
    {
        $oldAttributes = $location->attributesToArray();
        $location->update($request->validated());
        $auditLogger->recordUpdated('location.updated', $location, $oldAttributes, $request->user());

        return new LocationResource($location->refresh());
    }
}
