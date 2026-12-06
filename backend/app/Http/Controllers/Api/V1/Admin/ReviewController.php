<?php

namespace App\Http\Controllers\Api\V1\Admin;

use App\Http\Controllers\Controller;
use App\Http\Requests\HideReviewRequest;
use App\Http\Resources\ReviewResource;
use App\Models\AbuseReport;
use App\Models\Review;
use App\Services\ReviewService;
use App\Support\ApiResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class ReviewController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        $request->validate([
            'filter.status' => ['nullable', 'in:published,hidden'],
            'filter.reviewable_type' => ['nullable', 'in:property,user'],
            'filter.reported' => ['nullable', 'boolean'],
        ]);
        $filter = (array) $request->query('filter', []);

        $reviews = Review::query()
            ->with(['author', 'rental'])
            ->when($filter['status'] ?? null, fn ($query, $status) => $query->where('status', $status))
            ->when($filter['reviewable_type'] ?? null, fn ($query, $type) => $query->where('reviewable_type', $type))
            ->when(($filter['reported'] ?? null) === '1' || ($filter['reported'] ?? null) === true,
                fn ($query) => $query->whereHas('abuseReports'))
            ->orderByDesc('created_at')
            ->paginate(ApiResponse::perPage($request));

        return ApiResponse::paginated($reviews, ReviewResource::class, $request);
    }

    public function show(Review $review): ReviewResource
    {
        return new ReviewResource($review->load(['author', 'rental']));
    }

    public function hide(HideReviewRequest $request, Review $review, ReviewService $service): ReviewResource
    {
        return new ReviewResource($service->hide($review, $request->user(), $request->validated('reason')));
    }

    public function restore(Request $request, Review $review, ReviewService $service): ReviewResource
    {
        return new ReviewResource($service->restore($review, $request->user()));
    }

    public function destroy(Request $request, Review $review, ReviewService $service): JsonResponse
    {
        $service->deleteAsModerator($review, $request->user());

        return response()->json(['data' => null, 'meta' => ['deleted' => true]]);
    }
}
