<?php

namespace App\Http\Controllers\Api\V1\Admin;

use App\Enums\RentalListingStatus;
use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\RejectPropertyRequest;
use App\Http\Resources\RentalListingResource;
use App\Models\RentalListing;
use App\Services\ListingWorkflowService;
use App\Support\ApiResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class ListingController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        $request->validate([
            'filter.status' => ['nullable', Rule::enum(RentalListingStatus::class)],
            'filter.rentable_type' => ['nullable', 'in:unit,room,bed'],
            'filter.q' => ['nullable', 'string', 'max:100'],
        ]);
        $filter = (array) $request->query('filter', []);
        $listings = RentalListing::query()->with(['createdBy', 'unit.property'])
            ->when($filter['status'] ?? null, fn ($query, $status) => $query->where('status', $status))
            ->when($filter['rentable_type'] ?? null, fn ($query, $type) => $query->where('rentable_type', $type))
            ->when($filter['q'] ?? null, fn ($query, $term) => $query->where('title', 'like', '%'.addcslashes($term, '%_\\').'%'))
            ->orderByRaw("CASE WHEN status = 'pending_review' THEN 0 ELSE 1 END")
            ->orderByDesc('submitted_at')->orderByDesc('id')
            ->paginate(ApiResponse::perPage($request));

        return ApiResponse::paginated($listings, RentalListingResource::class, $request);
    }

    public function show(RentalListing $listing): RentalListingResource
    {
        return new RentalListingResource($listing->load(['createdBy', 'unit.property']));
    }

    public function approve(Request $request, RentalListing $listing, ListingWorkflowService $workflow): RentalListingResource
    {
        return new RentalListingResource($workflow->approve($listing, $request->user()));
    }

    public function reject(RejectPropertyRequest $request, RentalListing $listing, ListingWorkflowService $workflow): RentalListingResource
    {
        return new RentalListingResource($workflow->reject($listing, $request->user(), $request->validated('reason')));
    }

    public function suspend(RejectPropertyRequest $request, RentalListing $listing, ListingWorkflowService $workflow): RentalListingResource
    {
        return new RentalListingResource($workflow->suspend($listing, $request->user(), $request->validated('reason')));
    }

    public function restore(Request $request, RentalListing $listing, ListingWorkflowService $workflow): RentalListingResource
    {
        return new RentalListingResource($workflow->restore($listing, $request->user()));
    }
}
