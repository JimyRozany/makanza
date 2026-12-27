<?php

namespace App\Http\Controllers\Api\V1\Admin;

use App\Enums\ListingPurpose;
use App\Enums\RentalListingStatus;
use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\RejectPropertyRequest;
use App\Http\Resources\RentalListingResource;
use App\Models\Campaign;
use App\Models\RentalListing;
use App\Services\ListingFeatureService;
use App\Services\ListingWorkflowService;
use App\Support\ApiResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Validation\Rule;

class ListingController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        $request->validate([
            'filter.status' => ['nullable', Rule::enum(RentalListingStatus::class)],
            'filter.purpose' => ['nullable', Rule::enum(ListingPurpose::class)],
            'filter.edited_needs_review' => ['nullable', 'boolean'],
            'filter.is_featured' => ['nullable', 'boolean'],
            'filter.q' => ['nullable', 'string', 'max:100'],
        ]);
        $filter = (array) $request->query('filter', []);
        $listings = RentalListing::query()->with(['createdBy', 'unit.property'])
            ->when($filter['status'] ?? null, fn ($query, $status) => $query->where('status', $status))
            ->when($filter['purpose'] ?? null, fn ($query, $purpose) => $query->where('purpose', $purpose))
            ->when(isset($filter['edited_needs_review']), fn ($query) => $query->where('edited_needs_review', filter_var($filter['edited_needs_review'], FILTER_VALIDATE_BOOLEAN)))
            ->when(isset($filter['is_featured']), fn ($query) => filter_var($filter['is_featured'], FILTER_VALIDATE_BOOLEAN)
                ? $query->featured()
                : $query->where(fn ($q) => $q->whereNull('featured_at')->orWhere('featured_until', '<=', now())))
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

    /** Stage R D103 post-moderation: the admin reviewed a published edit and clears its flag. */
    public function editReviewed(Request $request, RentalListing $listing, ListingWorkflowService $workflow): RentalListingResource
    {
        return new RentalListingResource($workflow->markEditReviewed($listing, $request->user()));
    }

    /** Stage R D94 (moved from properties): admin placement without credits, optionally inside a featured campaign. */
    public function feature(Request $request, RentalListing $listing, ListingFeatureService $features): RentalListingResource
    {
        $data = $request->validate([
            'featured_until' => ['nullable', 'date', 'after:now'],
            'campaign_id' => ['nullable', 'integer', 'exists:campaigns,id'],
        ]);
        $campaign = isset($data['campaign_id']) ? Campaign::query()->find($data['campaign_id']) : null;
        $until = isset($data['featured_until']) ? Carbon::parse($data['featured_until']) : null;

        return new RentalListingResource($features->setFeatured($listing, true, $request->user(), $until, $campaign));
    }

    public function unfeature(Request $request, RentalListing $listing, ListingFeatureService $features): RentalListingResource
    {
        return new RentalListingResource($features->setFeatured($listing, false, $request->user()));
    }
}
