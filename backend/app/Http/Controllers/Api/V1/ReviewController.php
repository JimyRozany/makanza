<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Requests\StoreReviewRequest;
use App\Http\Requests\UpdateReviewRequest;
use App\Http\Resources\ReviewResource;
use App\Models\Review;
use App\Services\ReviewService;
use App\Support\ApiResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class ReviewController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        $reviews = Review::query()
            ->where('author_id', $request->user()->id)
            ->with(['author', 'rental'])
            ->orderByDesc('created_at')
            ->paginate(ApiResponse::perPage($request));

        return ApiResponse::paginated($reviews, ReviewResource::class, $request);
    }

    public function store(StoreReviewRequest $request, ReviewService $service): JsonResponse
    {
        $review = $service->create($request->user(), $request->validated());

        return (new ReviewResource($review))->response()->setStatusCode(201);
    }

    public function update(UpdateReviewRequest $request, Review $review, ReviewService $service): ReviewResource
    {
        $updated = $service->update($review, $request->user(), $request->validated());

        return new ReviewResource($updated);
    }

    public function destroy(Request $request, Review $review, ReviewService $service): JsonResponse
    {
        $service->deleteOwn($review, $request->user());

        return response()->json(['data' => null, 'meta' => ['deleted' => true]]);
    }
}
