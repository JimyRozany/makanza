<?php

namespace App\Http\Controllers\Api\V1\Landlord;

use App\Enums\RecordStatus;
use App\Exceptions\ApiException;
use App\Http\Controllers\Controller;
use App\Http\Requests\Landlord\SaveRoomRequest;
use App\Http\Resources\RoomResource;
use App\Models\PropertyUnit;
use App\Models\Room;
use App\Services\ListingWorkflowService;
use App\Support\ApiResponse;
use Illuminate\Foundation\Auth\Access\AuthorizesRequests;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

class RoomController extends Controller
{
    use AuthorizesRequests;

    public function index(Request $request, PropertyUnit $landlordUnit): JsonResponse
    {
        $this->authorize('manage', $landlordUnit);
        $request->validate(['filter.status' => ['nullable', Rule::enum(RecordStatus::class)]]);
        $filter = (array) $request->query('filter', []);
        $rooms = $landlordUnit->rooms()->withCount('beds')
            ->when($filter['status'] ?? null, fn ($query, $status) => $query->where('status', $status))
            ->orderBy('name')->orderBy('id')->paginate(ApiResponse::perPage($request));

        return ApiResponse::paginated($rooms, RoomResource::class, $request);
    }

    public function store(SaveRoomRequest $request, PropertyUnit $landlordUnit): JsonResponse
    {
        $this->authorize('manage', $landlordUnit);
        $this->ensureWritableUnit($landlordUnit);
        $this->ensureRoomRentalAllowed($landlordUnit);
        $room = $landlordUnit->rooms()->create($request->validated() + ['status' => RecordStatus::Active]);
        $this->syncPrice($landlordUnit);

        return (new RoomResource($room->refresh()))->response()->setStatusCode(201);
    }

    public function show(Room $landlordRoom): RoomResource
    {
        $this->authorize('manage', $landlordRoom);

        return new RoomResource($landlordRoom->loadCount('beds'));
    }

    public function update(SaveRoomRequest $request, Room $landlordRoom): RoomResource
    {
        $this->authorize('manage', $landlordRoom);
        $this->ensureWritableUnit($landlordRoom->unit);
        if ($landlordRoom->isArchived()) {
            throw new ApiException('room_archived', 'This room is archived. Restore it before changing it.', 422);
        }
        $landlordRoom->update($request->validated());
        $this->syncPrice($landlordRoom->unit);

        return new RoomResource($landlordRoom->refresh());
    }

    public function destroy(Room $landlordRoom, ListingWorkflowService $workflow): Response
    {
        $this->authorize('manage', $landlordRoom);
        DB::transaction(function () use ($landlordRoom, $workflow): void {
            $room = Room::query()->lockForUpdate()->findOrFail($landlordRoom->id);
            if ($room->status === RecordStatus::Archived) {
                return;
            }
            $workflow->assertCanArchiveRoom($room);
            $room->status = RecordStatus::Archived;
            $room->save();
            $workflow->syncPlacePrice($room->unit);
        });

        return response()->noContent();
    }

    public function restore(Room $landlordRoom): RoomResource
    {
        $this->authorize('manage', $landlordRoom);
        $this->ensureWritableUnit($landlordRoom->unit);
        if ($landlordRoom->status === RecordStatus::Archived) {
            $landlordRoom->status = RecordStatus::Active;
            $landlordRoom->save();
            $this->syncPrice($landlordRoom->unit);
        }

        return new RoomResource($landlordRoom->refresh());
    }

    private function ensureWritableUnit(PropertyUnit $unit): void
    {
        if ($unit->property->isArchived()) {
            throw new ApiException('property_archived', 'Restore the property before changing its rooms.', 422);
        }
        if ($unit->isArchived()) {
            throw new ApiException('unit_archived', 'This unit is archived.', 422);
        }
    }

    /** Stage R D102: rooms and beds are rented separately only on a type that allows it (apartment, villa). */
    private function ensureRoomRentalAllowed(PropertyUnit $unit): void
    {
        if (! $unit->property->propertyType?->allows_room_rental) {
            throw new ApiException('rental_mode_conflict', 'This property type does not rent rooms or beds separately.', 422);
        }
    }

    private function syncPrice(PropertyUnit $unit): void
    {
        app(ListingWorkflowService::class)->syncPlacePrice($unit);
    }
}
