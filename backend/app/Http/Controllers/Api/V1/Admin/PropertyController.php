<?php

namespace App\Http\Controllers\Api\V1\Admin;

use App\Enums\PropertyApprovalStatus;
use App\Enums\RecordStatus;
use App\Enums\RentalListingStatus;
use App\Exceptions\ApiException;
use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\RejectPropertyRequest;
use App\Http\Requests\Landlord\SavePropertyRequest;
use App\Http\Resources\PropertyResource;
use App\Models\Campaign;
use App\Models\Property;
use App\Models\User;
use App\Services\ListingWorkflowService;
use App\Services\PropertyApprovalService;
use App\Support\ApiResponse;
use Illuminate\Foundation\Auth\Access\AuthorizesRequests;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

/** Platform property operations are permission-gated by their routes. */
class PropertyController extends Controller
{
    use AuthorizesRequests;

    public function approve(Property $property, PropertyApprovalService $approval): PropertyResource
    {
        return new PropertyResource($approval->approve($property, request()->user())->load(['propertyType', 'location', 'landlord']));
    }

    public function reject(RejectPropertyRequest $request, Property $property, PropertyApprovalService $approval): PropertyResource
    {
        return new PropertyResource($approval->reject($property, $request->user(), $request->validated('reason')));
    }

    public function revoke(RejectPropertyRequest $request, Property $property, PropertyApprovalService $approval): PropertyResource
    {
        return new PropertyResource($approval->revoke($property, $request->user(), $request->validated('reason')));
    }

    public function feature(Request $request, Property $property, PropertyApprovalService $approval): PropertyResource
    {
        $data = $request->validate([
            'featured_until' => ['nullable', 'date', 'after:now'],
            'campaign_id' => ['nullable', 'integer', 'exists:campaigns,id'],
        ]);
        $campaign = isset($data['campaign_id']) ? Campaign::query()->find($data['campaign_id']) : null;
        $until = isset($data['featured_until']) ? Carbon::parse($data['featured_until']) : null;

        return new PropertyResource($approval->setFeatured($property, true, $request->user(), $until, $campaign));
    }

    public function unfeature(Request $request, Property $property, PropertyApprovalService $approval): PropertyResource
    {
        return new PropertyResource($approval->setFeatured($property, false, $request->user()));
    }

    public function index(Request $request): JsonResponse
    {
        $request->validate([
            'filter.status' => ['nullable', Rule::enum(RecordStatus::class)],
            'filter.landlord_id' => ['nullable', 'integer'],
            'filter.location_id' => ['nullable', 'integer'],
            'filter.q' => ['nullable', 'string', 'max:100'],
            'filter.approval_status' => ['nullable', 'in:pending,approved,rejected'],
            'filter.is_featured' => ['nullable', 'boolean'],
            'filter.display_status' => ['nullable', 'in:pending,approved,rejected,available,rented,inactive'],
        ]);
        $filter = (array) $request->query('filter', []);

        $properties = Property::query()
            ->with(['propertyType', 'location', 'landlord'])
            ->withCount(['units', 'listings as pending_listings_count' => fn ($q) => $q->where('rental_listings.status', RentalListingStatus::PendingReview)])
            ->when($filter['status'] ?? null, fn ($q, $v) => $q->where('status', $v))
            ->when($filter['landlord_id'] ?? null, fn ($q, $v) => $q->where('landlord_id', (int) $v))
            ->when($filter['location_id'] ?? null, fn ($q, $v) => $q->where('location_id', (int) $v))
            ->when($filter['q'] ?? null, fn ($q, $v) => $q->where('title', 'like', '%'.addcslashes($v, '%_\\').'%'))
            ->when($filter['approval_status'] ?? null, fn ($q, $v) => $q->where('approval_status', $v))
            ->when(isset($filter['is_featured']), fn ($q) => $q->where('is_featured', filter_var($filter['is_featured'], FILTER_VALIDATE_BOOLEAN)))
            ->when($filter['display_status'] ?? null, function ($query, string $displayStatus): void {
                if ($displayStatus === 'inactive') {
                    $query->where('status', RecordStatus::Archived);
                } elseif (in_array($displayStatus, ['pending', 'rejected'], true)) {
                    $query->where('approval_status', $displayStatus);
                } else {
                    $query->where('status', RecordStatus::Active)->where('approval_status', PropertyApprovalStatus::Approved);
                    if ($displayStatus === 'available') {
                        $query->withFreePlace();
                    } elseif ($displayStatus === 'rented') {
                        $query->whereNot(fn ($approved) => $approved->withFreePlace());
                    }
                }
            })
            ->orderByDesc('created_at')->orderByDesc('id')
            ->paginate(ApiResponse::perPage($request));

        return ApiResponse::paginated($properties, PropertyResource::class, $request);
    }

    public function show(Property $property): PropertyResource
    {
        return new PropertyResource($property->load(['propertyType', 'location', 'landlord', 'amenities', 'units.amenities', 'images', 'nearbyPlaces.location']));
    }

    public function store(SavePropertyRequest $request): JsonResponse
    {
        $owner = $request->validate(['landlord_id' => ['required', 'integer', 'exists:users,id']]);
        $landlord = User::query()->findOrFail($owner['landlord_id']);
        if (! $landlord->hasRole('landlord')) {
            throw new ApiException('invalid_owner', 'The selected user is not an owner.', 422);
        }
        $data = $request->validated();
        $amenityIds = $data['amenity_ids'] ?? [];
        unset($data['amenity_ids']);
        $property = DB::transaction(function () use ($owner, $data, $amenityIds): Property {
            $property = new Property($data);
            $property->landlord_id = $owner['landlord_id'];
            $property->status = RecordStatus::Active;
            $property->approval_status = PropertyApprovalStatus::Approved;
            $property->save();
            $property->amenities()->sync($amenityIds);

            return $property;
        });

        return (new PropertyResource($property->load(['propertyType', 'location', 'amenities'])))->response()->setStatusCode(201);
    }

    public function update(SavePropertyRequest $request, Property $property): PropertyResource
    {
        $this->authorize('manage', $property);
        $data = $request->validated();
        $amenityIds = $data['amenity_ids'] ?? null;
        unset($data['amenity_ids']);
        DB::transaction(function () use ($property, $data, $amenityIds): void {
            $property->update($data);
            if ($amenityIds !== null) {
                $property->amenities()->sync($amenityIds);
            }
        });

        return new PropertyResource($property->refresh()->load(['propertyType', 'location', 'amenities']));
    }

    public function destroy(Property $property, ListingWorkflowService $workflow): Response
    {
        $this->authorize('manage', $property);
        DB::transaction(function () use ($property, $workflow): void {
            $lockedProperty = Property::query()->lockForUpdate()->findOrFail($property->id);
            if ($lockedProperty->isArchived()) {
                return;
            }
            $lockedProperty->status = RecordStatus::Archived;
            $lockedProperty->save();
            $workflow->pausePublishedForProperty($lockedProperty, request()->user(), 'Property was archived by an administrator.');
        });

        return response()->noContent();
    }

    public function restore(Property $property): PropertyResource
    {
        $this->authorize('manage', $property);
        $property->status = RecordStatus::Active;
        $property->save();

        return new PropertyResource($property->refresh()->load(['propertyType', 'location', 'amenities']));
    }
}
