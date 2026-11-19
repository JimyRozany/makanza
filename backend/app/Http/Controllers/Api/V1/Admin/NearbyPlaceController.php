<?php

namespace App\Http\Controllers\Api\V1\Admin;

use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\SaveNearbyPlaceRequest;
use App\Http\Resources\Admin\NearbyPlaceResource;
use App\Models\NearbyPlace;
use App\Services\AuditLogger;
use App\Support\ApiResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/** Permission `nearby_places.manage` (route middleware). Places are deactivated, never deleted. */
class NearbyPlaceController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        $request->validate([
            'filter.location_id' => ['nullable', 'integer', 'min:1'],
            'filter.category' => ['nullable', 'string', 'max:50'],
            'filter.is_active' => ['nullable', 'boolean'],
            'filter.q' => ['nullable', 'string', 'max:100'],
        ]);
        $filter = (array) $request->query('filter', []);
        $places = NearbyPlace::query()->with('location')
            ->when($filter['location_id'] ?? null, fn ($query, $id) => $query->where('location_id', $id))
            ->when($filter['category'] ?? null, fn ($query, $category) => $query->where('category', $category))
            ->when(isset($filter['is_active']), fn ($query) => $query->where('is_active', filter_var($filter['is_active'], FILTER_VALIDATE_BOOLEAN)))
            ->when($filter['q'] ?? null, fn ($query, $term) => $query->where('name', 'like', '%'.addcslashes($term, '%_\\').'%'))
            ->orderBy('name')->orderBy('id')
            ->paginate(ApiResponse::perPage($request, 50, 200));

        return ApiResponse::paginated($places, NearbyPlaceResource::class, $request);
    }

    public function show(NearbyPlace $nearbyPlace): NearbyPlaceResource
    {
        return new NearbyPlaceResource($nearbyPlace->load('location'));
    }

    public function store(SaveNearbyPlaceRequest $request, AuditLogger $audit): JsonResponse
    {
        $place = NearbyPlace::query()->create($request->validated());
        $audit->recordCreated('nearby_place.created', $place, $request->user());

        return (new NearbyPlaceResource($place->refresh()->load('location')))->response()->setStatusCode(201);
    }

    public function update(SaveNearbyPlaceRequest $request, NearbyPlace $nearbyPlace, AuditLogger $audit): NearbyPlaceResource
    {
        $old = $nearbyPlace->attributesToArray();
        $nearbyPlace->update($request->validated());
        $audit->recordUpdated('nearby_place.updated', $nearbyPlace, $old, $request->user());

        return new NearbyPlaceResource($nearbyPlace->refresh()->load('location'));
    }
}
