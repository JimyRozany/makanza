<?php

namespace App\Http\Controllers\Api\V1\Landlord;

use App\Enums\RecordStatus;
use App\Exceptions\ApiException;
use App\Http\Controllers\Controller;
use App\Http\Requests\Landlord\SavePropertyRequest;
use App\Http\Resources\PropertyResource;
use App\Models\Property;
use App\Services\ListingWorkflowService;
use App\Services\PropertyService;
use App\Support\ApiResponse;
use Illuminate\Foundation\Auth\Access\AuthorizesRequests;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

/**
 * Landlord property management. Properties are always looked up through the authenticated
 * user (route binding `landlordProperty`), so another landlord's property is a 404.
 */
class PropertyController extends Controller
{
    use AuthorizesRequests;

    private const SORTS = ['created_at' => 'created_at', 'title' => 'title'];

    public function index(Request $request): JsonResponse
    {
        $request->validate([
            'filter.status' => ['nullable', Rule::enum(RecordStatus::class)],
            'filter.location_id' => ['nullable', 'integer'],
            'filter.q' => ['nullable', 'string', 'max:100'],
            'sort' => ['nullable', 'in:created_at,-created_at,title,-title'],
        ]);
        $filter = (array) $request->query('filter', []);
        $sort = (string) $request->query('sort', '-created_at');
        $column = self::SORTS[ltrim($sort, '-')];

        $properties = $request->user()->properties()
            ->with(['propertyType', 'location', 'coverImage', 'unit', 'latestOwnershipRequest', 'listings'])
            ->withCount('units')
            ->when($filter['status'] ?? null, fn ($q, $v) => $q->where('status', $v))
            ->when($filter['location_id'] ?? null, fn ($q, $v) => $q->where('location_id', (int) $v))
            ->when($filter['q'] ?? null, fn ($q, $v) => $q->where('title', 'like', '%'.addcslashes($v, '%_\\').'%'))
            ->orderBy($column, str_starts_with($sort, '-') ? 'desc' : 'asc')
            ->orderBy('id', 'desc')
            ->paginate(ApiResponse::perPage($request));

        return ApiResponse::paginated($properties, PropertyResource::class, $request);
    }

    /** Stage R D101/D103: creates the property and its hidden unit (specs); there is no approval step. */
    public function store(SavePropertyRequest $request, PropertyService $properties): JsonResponse
    {
        $property = $properties->create($request->user(), $request->validated());

        return (new PropertyResource($this->loaded($property)))->response()->setStatusCode(201);
    }

    public function show(Property $landlordProperty): PropertyResource
    {
        $this->authorize('manage', $landlordProperty);

        return new PropertyResource($this->loaded($landlordProperty));
    }

    public function update(SavePropertyRequest $request, Property $landlordProperty, PropertyService $properties): PropertyResource
    {
        $this->authorize('manage', $landlordProperty);
        $this->ensureNotArchived($landlordProperty);

        return new PropertyResource($this->loaded($properties->update($landlordProperty, $request->validated())));
    }

    /** DELETE archives the property (it is never hard-deleted). Idempotent. */
    public function destroy(Property $landlordProperty, ListingWorkflowService $workflow): Response
    {
        $this->authorize('manage', $landlordProperty);

        DB::transaction(function () use ($landlordProperty, $workflow): void {
            $property = Property::query()->lockForUpdate()->findOrFail($landlordProperty->id);
            if ($property->isArchived()) {
                return;
            }
            $property->status = RecordStatus::Archived;
            $property->save();
            $workflow->pausePublishedForProperty($property, request()->user(), 'Property was archived by its owner.');
        });

        return response()->noContent();
    }

    public function restore(Property $landlordProperty): PropertyResource
    {
        $this->authorize('manage', $landlordProperty);

        if ($landlordProperty->isArchived()) {
            $landlordProperty->status = RecordStatus::Active;
            $landlordProperty->save();
        }

        return new PropertyResource($this->loaded($landlordProperty));
    }

    private function loaded(Property $property): Property
    {
        return $property->load(['propertyType', 'location', 'amenities', 'images', 'unit.rooms.beds', 'latestOwnershipRequest', 'listings'])->loadCount('units');
    }

    private function ensureNotArchived(Property $property): void
    {
        if ($property->isArchived()) {
            throw new ApiException('property_archived', 'This property is archived. Restore it before changing it.', 422);
        }
    }
}
