<?php

namespace App\Http\Controllers\Api\V1\Tenant;

use App\Enums\RentalListingStatus;
use App\Exceptions\ApiException;
use App\Http\Controllers\Controller;
use App\Http\Resources\FavoriteResource;
use App\Models\Favorite;
use App\Models\RentalListing;
use App\Support\ApiResponse;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class FavoriteController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        $favorites = $request->user()->favorites()
            ->with(['listing.unit.property'])
            ->latest('created_at')->orderByDesc('id')
            ->paginate(ApiResponse::perPage($request));

        return ApiResponse::paginated($favorites, FavoriteResource::class, $request);
    }

    public function store(Request $request): JsonResponse
    {
        $data = $request->validate(['listing_id' => ['required', 'integer']]);

        // Only publicly visible listings can be favorited; unknown/hidden ids are 404 (no existence leak).
        $listing = RentalListing::query()->where('status', RentalListingStatus::Published)->find($data['listing_id']);
        if ($listing === null) {
            throw new ApiException('not_found', 'Listing not found.', 404);
        }

        try {
            $favorite = Favorite::query()->firstOrCreate(
                ['user_id' => $request->user()->id, 'rental_listing_id' => $listing->id],
            );
        } catch (UniqueConstraintViolationException) {
            $favorite = Favorite::query()->where(['user_id' => $request->user()->id, 'rental_listing_id' => $listing->id])->firstOrFail();
        }

        return (new FavoriteResource($favorite->refresh()->load('listing.unit.property')))
            ->response()->setStatusCode($favorite->wasRecentlyCreated ? 201 : 200);
    }

    public function destroy(Request $request, int $listing): JsonResponse
    {
        $request->user()->favorites()->where('rental_listing_id', $listing)->delete();

        return response()->json(null, 204);
    }
}
