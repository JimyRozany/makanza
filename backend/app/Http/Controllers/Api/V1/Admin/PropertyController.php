<?php

namespace App\Http\Controllers\Api\V1\Admin;

use App\Enums\RecordStatus;
use App\Enums\RentalListingStatus;
use App\Exceptions\ApiException;
use App\Http\Controllers\Controller;
use App\Http\Requests\Landlord\SavePropertyRequest;
use App\Http\Resources\PropertyResource;
use App\Models\Campaign;
use App\Models\Property;
use App\Models\User;
use App\Services\ListingWorkflowService;
use App\Services\PropertyFeatureService;
use App\Services\PropertyService;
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

    public function feature(Request $request, Property $property, PropertyFeatureService $approval): PropertyResource
    {
        $data = $request->validate([
            'featured_until' => ['nullable', 'date', 'after:now'],
            'campaign_id' => ['nullable', 'integer', 'exists:campaigns,id'],
        ]);
        $campaign = isset($data['campaign_id']) ? Campaign::query()->find($data['campaign_id']) : null;
        $until = isset($data['featured_until']) ? Carbon::parse($data['featured_until']) : null;

        return new PropertyResource($approval->setFeatured($property, true, $request->user(), $until, $campaign));
    }

    public function unfeature(Request $request, Property $property, PropertyFeatureService $approval): PropertyResource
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
            'filter.is_featured' => ['nullable', 'boolean'],
            'filter.display_status' => ['nullable', 'in:available,rented,inactive'],
        ]);
        $filter = (array) $request->query('filter', []);

        $properties = Property::query()
            ->with(['propertyType', 'location', 'landlord', 'unit', 'latestOwnershipRequest'])
            ->withCount(['units', 'listings as pending_listings_count' => fn ($q) => $q->where('rental_listings.status', RentalListingStatus::PendingReview)])
            ->when($filter['status'] ?? null, fn ($q, $v) => $q->where('status', $v))
            ->when($filter['landlord_id'] ?? null, fn ($q, $v) => $q->where('landlord_id', (int) $v))
            ->when($filter['location_id'] ?? null, fn ($q, $v) => $q->where('location_id', (int) $v))
            ->when($filter['q'] ?? null, fn ($q, $v) => $q->where('title', 'like', '%'.addcslashes($v, '%_\\').'%'))
            ->when(isset($filter['is_featured']), fn ($q) => $q->where('is_featured', filter_var($filter['is_featured'], FILTER_VALIDATE_BOOLEAN)))
            ->when($filter['display_status'] ?? null, function ($query, string $displayStatus): void {
                if ($displayStatus === 'inactive') {
                    $query->where('status', RecordStatus::Archived);
                } else {
                    $query->where('status', RecordStatus::Active);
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
        return new PropertyResource($property->load(['propertyType', 'location', 'landlord', 'amenities', 'units.amenities', 'unit.rooms.beds', 'images', 'nearbyPlaces.location', 'latestOwnershipRequest', 'listings']));
    }

    public function store(SavePropertyRequest $request, PropertyService $properties): JsonResponse
    {
        $owner = $request->validate(['landlord_id' => ['required', 'integer', 'exists:users,id']]);
        $landlord = User::query()->findOrFail($owner['landlord_id']);
        if (! $landlord->hasRole('landlord')) {
            throw new ApiException('invalid_owner', 'The selected user is not an owner.', 422);
        }
        $property = $properties->create($landlord, $request->validated());

        return (new PropertyResource($property->load(['propertyType', 'location', 'amenities', 'unit'])))->response()->setStatusCode(201);
    }

    public function update(SavePropertyRequest $request, Property $property, PropertyService $properties): PropertyResource
    {
        $this->authorize('manage', $property);

        return new PropertyResource($properties->update($property, $request->validated())->load(['propertyType', 'location', 'amenities', 'unit']));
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
