<?php

namespace App\Http\Controllers\Api\V1\Landlord;

use App\Enums\RecordStatus;
use App\Exceptions\ApiException;
use App\Http\Controllers\Controller;
use App\Http\Requests\Landlord\SaveBedRequest;
use App\Http\Resources\BedResource;
use App\Models\Bed;
use App\Models\Room;
use App\Services\ListingWorkflowService;
use App\Support\ApiResponse;
use Illuminate\Foundation\Auth\Access\AuthorizesRequests;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

class BedController extends Controller
{
    use AuthorizesRequests;

    public function index(Request $request, Room $landlordRoom): JsonResponse
    {
        $this->authorize('manage', $landlordRoom);
        $request->validate(['filter.status' => ['nullable', Rule::enum(RecordStatus::class)]]);
        $filter = (array) $request->query('filter', []);
        $beds = $landlordRoom->beds()
            ->when($filter['status'] ?? null, fn ($query, $status) => $query->where('status', $status))
            ->orderBy('label')->orderBy('id')->paginate(ApiResponse::perPage($request));

        return ApiResponse::paginated($beds, BedResource::class, $request);
    }

    public function store(SaveBedRequest $request, Room $landlordRoom): JsonResponse
    {
        $this->authorize('manage', $landlordRoom);
        $this->ensureWritableRoom($landlordRoom);
        if (! $landlordRoom->unit->property->propertyType?->allows_room_rental) {
            throw new ApiException('rental_mode_conflict', 'This property type does not rent rooms or beds separately.', 422);
        }
        $bed = $landlordRoom->beds()->create($request->validated() + ['status' => RecordStatus::Active]);
        $this->syncPrice($landlordRoom);

        return (new BedResource($bed->refresh()))->response()->setStatusCode(201);
    }

    public function show(Bed $landlordBed): BedResource
    {
        $this->authorize('manage', $landlordBed);

        return new BedResource($landlordBed);
    }

    public function update(SaveBedRequest $request, Bed $landlordBed): BedResource
    {
        $this->authorize('manage', $landlordBed);
        $this->ensureWritableRoom($landlordBed->room);
        if ($landlordBed->isArchived()) {
            throw new ApiException('bed_archived', 'This bed is archived. Restore it before changing it.', 422);
        }
        $landlordBed->update($request->validated());
        $this->syncPrice($landlordBed->room);

        return new BedResource($landlordBed->refresh());
    }

    public function destroy(Bed $landlordBed, ListingWorkflowService $workflow): Response
    {
        $this->authorize('manage', $landlordBed);
        DB::transaction(function () use ($landlordBed, $workflow): void {
            $bed = Bed::query()->lockForUpdate()->findOrFail($landlordBed->id);
            if ($bed->status === RecordStatus::Archived) {
                return;
            }
            $workflow->assertCanArchiveBed($bed);
            $bed->status = RecordStatus::Archived;
            $bed->save();
            $workflow->syncPlacePrice($bed->room->unit);
        });

        return response()->noContent();
    }

    public function restore(Bed $landlordBed): BedResource
    {
        $this->authorize('manage', $landlordBed);
        $this->ensureWritableRoom($landlordBed->room);
        if ($landlordBed->status === RecordStatus::Archived) {
            $landlordBed->status = RecordStatus::Active;
            $landlordBed->save();
            $this->syncPrice($landlordBed->room);
        }

        return new BedResource($landlordBed->refresh());
    }

    private function ensureWritableRoom(Room $room): void
    {
        if ($room->isArchived()) {
            throw new ApiException('room_archived', 'This room is archived.', 422);
        }
        if ($room->unit->isArchived()) {
            throw new ApiException('unit_archived', 'This unit is archived.', 422);
        }
        if ($room->unit->property->isArchived()) {
            throw new ApiException('property_archived', 'This property is archived.', 422);
        }
    }

    private function syncPrice(Room $room): void
    {
        app(ListingWorkflowService::class)->syncPlacePrice($room->unit);
    }
}
