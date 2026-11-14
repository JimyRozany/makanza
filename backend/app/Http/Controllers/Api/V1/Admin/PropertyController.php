<?php

namespace App\Http\Controllers\Api\V1\Admin;

use App\Enums\RecordStatus;
use App\Http\Controllers\Controller;
use App\Http\Resources\PropertyResource;
use App\Models\Property;
use App\Support\ApiResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/** Read-only platform view of all properties. Permission `properties.view_all` (route middleware). */
class PropertyController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        $request->validate([
            'filter.status' => ['nullable', Rule::enum(RecordStatus::class)],
            'filter.landlord_id' => ['nullable', 'integer'],
            'filter.location_id' => ['nullable', 'integer'],
            'filter.q' => ['nullable', 'string', 'max:100'],
        ]);
        $filter = (array) $request->query('filter', []);

        $properties = Property::query()
            ->with(['propertyType', 'location', 'landlord'])
            ->withCount('units')
            ->when($filter['status'] ?? null, fn ($q, $v) => $q->where('status', $v))
            ->when($filter['landlord_id'] ?? null, fn ($q, $v) => $q->where('landlord_id', (int) $v))
            ->when($filter['location_id'] ?? null, fn ($q, $v) => $q->where('location_id', (int) $v))
            ->when($filter['q'] ?? null, fn ($q, $v) => $q->where('title', 'like', '%'.addcslashes($v, '%_\\').'%'))
            ->orderByDesc('created_at')->orderByDesc('id')
            ->paginate(ApiResponse::perPage($request));

        return ApiResponse::paginated($properties, PropertyResource::class, $request);
    }

    public function show(Property $property): PropertyResource
    {
        return new PropertyResource($property->load(['propertyType', 'location', 'landlord', 'amenities', 'units.amenities', 'images']));
    }
}
