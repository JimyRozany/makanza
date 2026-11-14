<?php

namespace App\Support;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;
use Illuminate\Pagination\LengthAwarePaginator;

/** Builds the paginated response shape documented in docs/API_SPECIFICATION.md. */
final class ApiResponse
{
    /** @param class-string<JsonResource> $resource */
    public static function paginated(LengthAwarePaginator $paginator, string $resource, Request $request): JsonResponse
    {
        return response()->json([
            'data' => $resource::collection($paginator->getCollection())->resolve($request),
            'meta' => [
                'current_page' => $paginator->currentPage(),
                'per_page' => $paginator->perPage(),
                'total' => $paginator->total(),
                'last_page' => $paginator->lastPage(),
            ],
            'links' => [
                'next' => $paginator->nextPageUrl(),
                'prev' => $paginator->previousPageUrl(),
            ],
        ]);
    }

    /** `per_page` query value clamped to 1..$max (the API-wide cap is 50, reference data allows more). */
    public static function perPage(Request $request, int $default = 20, int $max = 50): int
    {
        return max(1, min($max, (int) $request->query('per_page', $default)));
    }
}
