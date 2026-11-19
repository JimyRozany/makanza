<?php

namespace App\Http\Controllers\Api\V1\Admin;

use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\SaveAmenityRequest;
use App\Http\Resources\Admin\AmenityResource;
use App\Models\Amenity;
use App\Services\AuditLogger;
use App\Support\ApiResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/** Permission is enforced by route middleware. No delete: deactivate with is_active=false. */
class AmenityController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        $request->validate([
            'filter.is_active' => ['nullable', 'boolean'],
            'filter.q' => ['nullable', 'string', 'max:100'],
        ]);
        $filter = (array) $request->query('filter', []);

        $items = Amenity::query()
            ->when(isset($filter['is_active']), fn ($q) => $q->where('is_active', filter_var($filter['is_active'], FILTER_VALIDATE_BOOLEAN)))
            ->when($filter['q'] ?? null, fn ($q, $v) => $q->where('name', 'like', '%'.addcslashes($v, '%_\\').'%'))
            ->orderBy('sort_order')->orderBy('name')
            ->paginate(ApiResponse::perPage($request, 50, 200));

        return ApiResponse::paginated($items, AmenityResource::class, $request);
    }

    public function show(Amenity $amenity): AmenityResource
    {
        return new AmenityResource($amenity);
    }

    public function store(SaveAmenityRequest $request, AuditLogger $auditLogger): JsonResponse
    {
        $item = Amenity::create($request->validated());
        $auditLogger->recordCreated('amenity.created', $item, $request->user());

        return (new AmenityResource($item->refresh()))->response()->setStatusCode(201);
    }

    public function update(SaveAmenityRequest $request, Amenity $amenity, AuditLogger $auditLogger): AmenityResource
    {
        $oldAttributes = $amenity->attributesToArray();
        $amenity->update($request->validated());
        $auditLogger->recordUpdated('amenity.updated', $amenity, $oldAttributes, $request->user());

        return new AmenityResource($amenity->refresh());
    }
}
