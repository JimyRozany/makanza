<?php

namespace App\Http\Controllers\Api\V1\Catalog;

use App\Enums\LocationType;
use App\Http\Controllers\Controller;
use App\Http\Resources\LocationDetailResource;
use App\Http\Resources\LocationResource;
use App\Models\Location;
use App\Support\ApiResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class LocationController extends Controller
{
    /** GET /locations: active locations. filter[type], filter[parent_id] (id or "root"), filter[q]. */
    public function index(Request $request): JsonResponse
    {
        $request->validate([
            'filter.type' => ['nullable', Rule::enum(LocationType::class)],
            'filter.parent_id' => ['nullable', 'regex:/^(\d+|root)$/'],
            'filter.q' => ['nullable', 'string', 'max:100'],
        ]);

        $filter = (array) $request->query('filter', []);

        $locations = Location::query()
            ->active()
            ->when($filter['type'] ?? null, fn ($q, $type) => $q->where('type', $type))
            ->when($filter['parent_id'] ?? null, fn ($q, $parent) => $parent === 'root'
                ? $q->whereNull('parent_id')
                : $q->where('parent_id', (int) $parent))
            ->when($filter['q'] ?? null, fn ($q, $term) => $q->where('name', 'like', '%'.addcslashes($term, '%_\\').'%'))
            ->orderBy('name')
            ->orderBy('id')
            ->paginate(ApiResponse::perPage($request, 100, 200));

        return ApiResponse::paginated($locations, LocationResource::class, $request);
    }

    /** GET /locations/{id}: inactive locations are hidden from the public. */
    public function show(int $id): LocationDetailResource
    {
        return new LocationDetailResource(Location::query()->active()->findOrFail($id));
    }
}
