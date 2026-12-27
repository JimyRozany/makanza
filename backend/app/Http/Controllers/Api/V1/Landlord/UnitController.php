<?php

namespace App\Http\Controllers\Api\V1\Landlord;

use App\Enums\RecordStatus;
use App\Exceptions\ApiException;
use App\Http\Controllers\Controller;
use App\Http\Requests\Landlord\SaveUnitRequest;
use App\Http\Resources\PropertyUnitResource;
use App\Models\Property;
use App\Models\PropertyUnit;
use App\Services\RentableAvailability;
use App\Support\ApiResponse;
use Illuminate\Foundation\Auth\Access\AuthorizesRequests;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

/**
 * Stage R D110 (2): each property has one hidden unit, created with the property (no create/archive here).
 * Its specs are edited with the property (`specs`) or here. Units of the landlord's own properties. Properties/units are resolved through ownership
 * scoped route bindings (`landlordProperty`, `landlordUnit`): anything else is a 404.
 */
class UnitController extends Controller
{
    use AuthorizesRequests;

    public function index(Request $request, Property $landlordProperty): JsonResponse
    {
        $this->authorize('manage', $landlordProperty);
        $request->validate(['filter.status' => ['nullable', Rule::enum(RecordStatus::class)]]);
        $filter = (array) $request->query('filter', []);

        $units = $landlordProperty->units()
            ->with('amenities')
            ->when($filter['status'] ?? null, fn ($q, $v) => $q->where('status', $v))
            ->orderBy('name')->orderBy('id')
            ->paginate(ApiResponse::perPage($request));

        return ApiResponse::paginated($units, PropertyUnitResource::class, $request);
    }

    public function show(PropertyUnit $landlordUnit): PropertyUnitResource
    {
        $this->authorize('manage', $landlordUnit);

        return new PropertyUnitResource($landlordUnit->load('amenities'));
    }

    public function occupancy(PropertyUnit $landlordUnit, RentableAvailability $availability): JsonResponse
    {
        $this->authorize('manage', $landlordUnit);

        return response()->json(['data' => $availability->unitSummary($landlordUnit)]);
    }

    public function update(SaveUnitRequest $request, PropertyUnit $landlordUnit): PropertyUnitResource
    {
        $this->authorize('manage', $landlordUnit);
        if ($landlordUnit->property->isArchived()) {
            throw new ApiException('property_archived', 'The property is archived. Restore it before changing its units.', 422);
        }
        if ($landlordUnit->isArchived()) {
            throw new ApiException('unit_archived', 'This unit is archived. Restore it before changing it.', 422);
        }

        $data = $request->validated();
        $amenityIds = $data['amenity_ids'] ?? null;
        unset($data['amenity_ids']);

        DB::transaction(function () use ($landlordUnit, $data, $amenityIds): void {
            $unit = PropertyUnit::query()->lockForUpdate()->findOrFail($landlordUnit->id);
            $unit->update($data);
            if ($amenityIds !== null) {
                $unit->amenities()->sync($amenityIds);
            }
        });

        return new PropertyUnitResource($landlordUnit->refresh()->load('amenities'));
    }
}
