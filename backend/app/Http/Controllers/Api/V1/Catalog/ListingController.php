<?php

namespace App\Http\Controllers\Api\V1\Catalog;

use App\Enums\ListingAudience;
use App\Enums\ListingPurpose;
use App\Enums\PropertyCategory;
use App\Enums\RentalMode;
use App\Http\Controllers\Controller;
use App\Http\Resources\PublicRentalListingResource;
use App\Http\Resources\ReviewResource;
use App\Models\RentalListing;
use App\Models\Review;
use App\Models\University;
use App\Queries\ListingSearch;
use App\Services\ListingStatistics;
use App\Support\ApiResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Http\Response;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class ListingController extends Controller
{
    /** First-party random visitor id used only to count listing views (D96). */
    public const VISITOR_COOKIE = 'makanza_vid';

    public const FEATURED_BLOCK_SIZE = 4;

    public function index(Request $request, ListingSearch $search): JsonResponse
    {
        $listings = $search->query($this->searchFilters($request))->paginate(ApiResponse::perPage($request));

        return ApiResponse::paginated($listings, PublicRentalListingResource::class, $request);
    }

    /**
     * Stage R D94: the featured block above the results — up to 4 featured listings matching the same filters,
     * in random order on every call (`sort` is ignored).
     */
    public function featured(Request $request, ListingSearch $search): AnonymousResourceCollection
    {
        $filters = $this->searchFilters($request);
        unset($filters['featured'], $filters['sort']);

        return PublicRentalListingResource::collection(
            $search->query($filters)->featured()->reorder()->inRandomOrder()->limit(self::FEATURED_BLOCK_SIZE)->get()
        );
    }

    /** @return array<string, mixed> validated `filter[...]` values plus `sort` */
    private function searchFilters(Request $request): array
    {
        $validated = $request->validate([
            'filter.purpose' => ['nullable', Rule::enum(ListingPurpose::class)],
            'filter.audience' => ['nullable', Rule::enum(ListingAudience::class)],
            'filter.category' => ['nullable', Rule::enum(PropertyCategory::class)],
            'filter.rental_mode' => ['nullable', Rule::enum(RentalMode::class)],
            'filter.location_id' => ['nullable', 'integer', 'min:1'],
            'filter.property_type_id' => ['nullable', 'integer', Rule::exists('property_types', 'id')->where('is_active', true)],
            'filter.university_id' => ['nullable', 'integer', 'exists:universities,id'],
            'filter.max_distance_km' => ['nullable', 'numeric', 'between:0.1,500'],
            'filter.bedrooms' => ['nullable', 'integer', 'min:0'],
            'filter.bathrooms' => ['nullable', 'integer', 'min:0'],
            'filter.currency_code' => ['nullable', 'string', 'size:3', 'exists:currencies,code'],
            'filter.min_price' => ['nullable', 'numeric', 'min:0'],
            'filter.max_price' => ['nullable', 'numeric', 'min:0', 'gte:filter.min_price'],
            'filter.featured' => ['nullable', 'boolean'],
            'filter.amenity_ids' => ['nullable', 'array', 'max:20'],
            'filter.amenity_ids.*' => ['integer', Rule::exists('amenities', 'id')->where('is_active', true)],
            'filter.available_on' => ['nullable', 'date_format:Y-m-d'],
            'filter.q' => ['nullable', 'string', 'max:100'],
            'sort' => ['nullable', Rule::in(['recommended', 'featured', 'newest', 'price_asc', 'price_desc'])],
        ]);
        $filters = (array) ($validated['filter'] ?? []);
        if (isset($filters['university_id']) !== isset($filters['max_distance_km'])) {
            throw ValidationException::withMessages([
                'filter.university_id' => [__('University and maximum distance must be provided together.')],
                'filter.max_distance_km' => [__('University and maximum distance must be provided together.')],
            ]);
        }
        if (isset($filters['university_id'])) {
            $university = University::query()->active()->find($filters['university_id']);
            if (! $university || $university->latitude === null || $university->longitude === null) {
                throw ValidationException::withMessages([
                    'filter.university_id' => [__('Choose an active university with coordinates.')],
                ]);
            }
            $filters['university_latitude'] = (float) $university->latitude;
            $filters['university_longitude'] = (float) $university->longitude;
            $filters['max_distance_km'] = (float) $filters['max_distance_km'];
        }

        return $filters + ['sort' => $validated['sort'] ?? 'recommended'];
    }

    public function show(string $slug, ListingSearch $search): PublicRentalListingResource
    {
        /** @var RentalListing $listing */
        $listing = $search->query()->where('slug', $slug)->firstOrFail();

        return new PublicRentalListingResource($listing);
    }

    /**
     * Stage R D96: the website calls this from the browser when a listing detail page is shown (the page itself is
     * rendered on the server, so the GET above cannot identify the visitor). One view per visitor per listing per
     * day; the owner is not counted. The visitor is the signed-in user, else a random first-party cookie — no IP.
     */
    public function recordView(Request $request, string $slug, ListingSearch $search, ListingStatistics $statistics): Response
    {
        /** @var RentalListing $listing */
        $listing = $search->query()->where('slug', $slug)->firstOrFail();
        $visitorId = (string) $request->cookie(self::VISITOR_COOKIE, '');
        $isNewVisitor = preg_match('/^[A-Za-z0-9]{32,64}$/', $visitorId) !== 1;
        if ($isNewVisitor) {
            $visitorId = Str::random(40);
        }
        $statistics->recordView($listing, $request->user('sanctum'), $visitorId);

        $response = response()->noContent();

        return $isNewVisitor
            ? $response->withCookie(cookie(self::VISITOR_COOKIE, $visitorId, 60 * 24 * 365, '/', null, null, true, false, 'lax'))
            : $response;
    }

    public function reviews(Request $request, string $slug, ListingSearch $search): JsonResponse
    {
        /** @var RentalListing $listing */
        $listing = $search->query()->where('slug', $slug)->firstOrFail();
        $propertyId = $listing->unit?->property_id;

        if (! $propertyId) {
            return response()->json([
                'data' => [],
                'meta' => ['average' => null, 'count' => 0, 'distribution' => [1 => 0, 2 => 0, 3 => 0, 4 => 0, 5 => 0]],
            ]);
        }

        $reviews = Review::query()
            ->where('reviewable_type', 'property')
            ->where('reviewable_id', $propertyId)
            ->where('status', 'published')
            ->with('author')
            ->orderByDesc('created_at')
            ->paginate(ApiResponse::perPage($request));

        ['average' => $average, 'count' => $count, 'distribution' => $distribution] = Review::publishedSummaryForProperty($propertyId);

        $response = ApiResponse::paginated($reviews, ReviewResource::class, $request);
        $body = $response->getData(true);
        $body['meta']['average'] = $average;
        $body['meta']['count'] = $count;
        $body['meta']['distribution'] = $distribution;

        return response()->json($body);
    }
}
