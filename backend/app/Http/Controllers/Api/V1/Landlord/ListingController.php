<?php

namespace App\Http\Controllers\Api\V1\Landlord;

use App\Enums\ListingPurpose;
use App\Enums\RentalListingStatus;
use App\Http\Controllers\Controller;
use App\Http\Requests\Landlord\CreateListingRequest;
use App\Http\Requests\Landlord\SaveListingRequest;
use App\Http\Resources\RentalListingResource;
use App\Models\RentalListing;
use App\Services\ListingFeatureService;
use App\Services\ListingWorkflowService;
use App\Support\ApiResponse;
use Illuminate\Foundation\Auth\Access\AuthorizesRequests;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class ListingController extends Controller
{
    use AuthorizesRequests;

    public function index(Request $request): JsonResponse
    {
        $this->authorize('viewAny', RentalListing::class);
        $request->validate([
            'filter.status' => ['nullable', Rule::enum(RentalListingStatus::class)],
            'filter.purpose' => ['nullable', Rule::enum(ListingPurpose::class)],
            'filter.property_id' => ['nullable', 'integer'],
        ]);
        $filter = (array) $request->query('filter', []);
        $listings = RentalListing::query()->where('created_by', $request->user()->id)
            ->when($filter['status'] ?? null, fn ($query, $status) => $query->where('status', $status))
            ->with('unit')
            ->when($filter['purpose'] ?? null, fn ($query, $purpose) => $query->where('purpose', $purpose))
            ->when($filter['property_id'] ?? null, fn ($query, $id) => $query->whereHas('unit', fn ($unit) => $unit->where('property_id', (int) $id)))
            ->orderByDesc('created_at')->orderByDesc('id')
            ->paginate(ApiResponse::perPage($request));

        return ApiResponse::paginated($listings, RentalListingResource::class, $request);
    }

    public function store(CreateListingRequest $request, ListingWorkflowService $workflow): JsonResponse
    {
        $this->authorize('create', RentalListing::class);
        $listing = $workflow->createDraft($request->user(), $request->validated());

        return (new RentalListingResource($listing))->response()->setStatusCode(201);
    }

    public function show(RentalListing $landlordListing): RentalListingResource
    {
        $this->authorize('view', $landlordListing);

        return new RentalListingResource($landlordListing);
    }

    public function update(SaveListingRequest $request, RentalListing $landlordListing, ListingWorkflowService $workflow): RentalListingResource
    {
        $this->authorize('update', $landlordListing);

        return new RentalListingResource($workflow->update($landlordListing, $request->user(), $request->validated()));
    }

    public function submit(Request $request, RentalListing $landlordListing, ListingWorkflowService $workflow): RentalListingResource
    {
        $this->authorize('update', $landlordListing);

        return new RentalListingResource($workflow->submit($landlordListing, $request->user()));
    }

    public function pause(Request $request, RentalListing $landlordListing, ListingWorkflowService $workflow): RentalListingResource
    {
        $this->authorize('update', $landlordListing);

        return new RentalListingResource($workflow->pause($landlordListing, $request->user()));
    }

    public function resume(Request $request, RentalListing $landlordListing, ListingWorkflowService $workflow): RentalListingResource
    {
        $this->authorize('update', $landlordListing);

        return new RentalListingResource($workflow->resume($landlordListing, $request->user()));
    }

    public function archive(Request $request, RentalListing $landlordListing, ListingWorkflowService $workflow): RentalListingResource
    {
        $this->authorize('update', $landlordListing);

        return new RentalListingResource($workflow->archive($landlordListing, $request->user()));
    }

    /** Stage R D102: an expired listing comes back (published, or for review when edited after it expired). */
    public function renew(Request $request, RentalListing $landlordListing, ListingWorkflowService $workflow): RentalListingResource
    {
        $this->authorize('update', $landlordListing);

        return new RentalListingResource($workflow->renew($landlordListing, $request->user()));
    }

    /** Stage R D102: the owner sold or rented the property; the listing closes for good. */
    public function close(Request $request, RentalListing $landlordListing, ListingWorkflowService $workflow): RentalListingResource
    {
        $this->authorize('update', $landlordListing);

        return new RentalListingResource($workflow->close($landlordListing, $request->user()));
    }

    /** Stage R D94: spend one plan credit to feature a published listing for 7 days. */
    public function feature(Request $request, RentalListing $landlordListing, ListingFeatureService $features): RentalListingResource
    {
        $this->authorize('update', $landlordListing);

        return new RentalListingResource($features->useCredit($landlordListing, $request->user()));
    }
}
