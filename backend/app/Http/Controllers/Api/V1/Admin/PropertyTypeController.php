<?php

namespace App\Http\Controllers\Api\V1\Admin;

use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\SavePropertyTypeRequest;
use App\Http\Resources\Admin\PropertyTypeResource;
use App\Models\PropertyType;
use App\Services\AuditLogger;
use App\Support\ApiResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/** Permission is enforced by route middleware. No delete: deactivate with is_active=false. */
class PropertyTypeController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        $request->validate([
            'filter.is_active' => ['nullable', 'boolean'],
            'filter.q' => ['nullable', 'string', 'max:100'],
        ]);
        $filter = (array) $request->query('filter', []);

        $items = PropertyType::query()
            ->when(isset($filter['is_active']), fn ($q) => $q->where('is_active', filter_var($filter['is_active'], FILTER_VALIDATE_BOOLEAN)))
            ->when($filter['q'] ?? null, fn ($q, $v) => $q->where('name', 'like', '%'.addcslashes($v, '%_\\').'%'))
            ->orderBy('sort_order')->orderBy('name')
            ->paginate(ApiResponse::perPage($request, 50, 200));

        return ApiResponse::paginated($items, PropertyTypeResource::class, $request);
    }

    public function show(PropertyType $propertyType): PropertyTypeResource
    {
        return new PropertyTypeResource($propertyType);
    }

    public function store(SavePropertyTypeRequest $request, AuditLogger $auditLogger): JsonResponse
    {
        $item = PropertyType::create($request->validated());
        $auditLogger->recordCreated('property_type.created', $item, $request->user());

        return (new PropertyTypeResource($item->refresh()))->response()->setStatusCode(201);
    }

    public function update(SavePropertyTypeRequest $request, PropertyType $propertyType, AuditLogger $auditLogger): PropertyTypeResource
    {
        $oldAttributes = $propertyType->attributesToArray();
        $propertyType->update($request->validated());
        $auditLogger->recordUpdated('property_type.updated', $propertyType, $oldAttributes, $request->user());

        return new PropertyTypeResource($propertyType->refresh());
    }
}
