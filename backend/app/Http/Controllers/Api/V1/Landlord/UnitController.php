<?php

namespace App\Http\Controllers\Api\V1\Landlord;

use App\Enums\RecordStatus;
use App\Exceptions\ApiException;
use App\Http\Controllers\Controller;
use App\Http\Requests\Landlord\SaveUnitRequest;
use App\Http\Resources\PropertyUnitResource;
use App\Models\Property;
use App\Models\PropertyUnit;
use App\Services\ListingWorkflowService;
use App\Support\ApiResponse;
use Illuminate\Foundation\Auth\Access\AuthorizesRequests;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Validation\Rule;

/**
 * Units of the landlord's own properties. Properties/units are resolved through ownership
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

    public function store(SaveUnitRequest $request, Property $landlordProperty): JsonResponse
    {
        $this->authorize('manage', $landlordProperty);
        if ($landlordProperty->isArchived()) {
            throw new ApiException('property_archived', 'Units cannot be added to an archived property.', 422);
        }

        $data = $request->validated();
        $amenityIds = $data['amenity_ids'] ?? [];
        unset($data['amenity_ids']);

        $unit = DB::transaction(function () use ($landlordProperty, $data, $amenityIds) {
            $unit = new PropertyUnit($data);
            $unit->property_id = $landlordProperty->id;
            $unit->status = RecordStatus::Active;
            $unit->save();
            $unit->refresh(); // pick up database defaults (bedrooms, bathrooms)
            $unit->amenities()->sync($amenityIds);

            return $unit;
        });

        return (new PropertyUnitResource($unit->load('amenities')))->response()->setStatusCode(201);
    }

    public function show(PropertyUnit $landlordUnit): PropertyUnitResource
    {
        $this->authorize('manage', $landlordUnit);

        return new PropertyUnitResource($landlordUnit->load('amenities'));
    }

    public function occupancy(PropertyUnit $landlordUnit, \App\Services\RentableAvailability $availability): JsonResponse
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
            $requestedMode = $data['rental_mode'] ?? null;
            if ($requestedMode !== null && $requestedMode !== $unit->rental_mode?->value && $this->hasNonTerminalRentalActivity($unit)) {
                throw new ApiException('rental_mode_conflict', 'Rental mode cannot change while this unit has active listings, bookings, or rentals.', 422);
            }

            $unit->update($data);
            if ($amenityIds !== null) {
                $unit->amenities()->sync($amenityIds);
            }
        });

        return new PropertyUnitResource($landlordUnit->refresh()->load('amenities'));
    }

    /** DELETE archives the unit. Idempotent. (Phase 3d: also blocked while it has an active listing.) */
    public function destroy(PropertyUnit $landlordUnit, ListingWorkflowService $workflow): Response
    {
        $this->authorize('manage', $landlordUnit);

        DB::transaction(function () use ($landlordUnit, $workflow): void {
            $unit = PropertyUnit::query()->lockForUpdate()->findOrFail($landlordUnit->id);
            if ($unit->isArchived()) {
                return;
            }
            $workflow->assertCanArchiveUnit($unit);
            $unit->status = RecordStatus::Archived;
            $unit->save();
        });

        return response()->noContent();
    }

    public function restore(PropertyUnit $landlordUnit): PropertyUnitResource
    {
        $this->authorize('manage', $landlordUnit);
        if ($landlordUnit->property->isArchived()) {
            throw new ApiException('property_archived', 'Restore the property before restoring its units.', 422);
        }

        if ($landlordUnit->isArchived()) {
            $landlordUnit->status = RecordStatus::Active;
            $landlordUnit->save();
        }

        return new PropertyUnitResource($landlordUnit->load('amenities'));
    }

    private function hasNonTerminalRentalActivity(PropertyUnit $unit): bool
    {
        if (Schema::hasTable('rental_listings') && DB::table('rental_listings')->where('unit_id', $unit->id)->where('status', '!=', 'archived')->exists()) {
            return true;
        }

        if (Schema::hasTable('bookings') && Schema::hasTable('rental_listings')) {
            $hasActiveBooking = DB::table('bookings')
                ->join('rental_listings', 'rental_listings.id', '=', 'bookings.rental_listing_id')
                ->where('rental_listings.unit_id', $unit->id)
                ->whereIn('bookings.status', ['pending', 'accepted'])
                ->exists();
            if ($hasActiveBooking) {
                return true;
            }
        }

        return Schema::hasTable('rentals') && DB::table('rentals')
            ->where('unit_id', $unit->id)
            ->whereIn('status', ['upcoming', 'active'])
            ->exists();
    }
}
