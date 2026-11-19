<?php

namespace App\Http\Controllers\Api\V1\Landlord;

use App\Enums\RentalListingStatus;
use App\Http\Controllers\Controller;
use App\Http\Requests\Landlord\CreateListingRequest;
use App\Http\Requests\Landlord\SaveListingRequest;
use App\Http\Resources\RentalListingResource;
use App\Models\RentalListing;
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
            'filter.rentable_type' => ['nullable', 'in:unit,room,bed'],
        ]);
        $filter = (array) $request->query('filter', []);
        $listings = RentalListing::query()->where('created_by', $request->user()->id)
            ->when($filter['status'] ?? null, fn ($query, $status) => $query->where('status', $status))
            ->when($filter['rentable_type'] ?? null, fn ($query, $type) => $query->where('rentable_type', $type))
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
}
