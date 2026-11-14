<?php

namespace App\Http\Controllers\Api\V1\Catalog;

use App\Http\Controllers\Controller;
use App\Http\Resources\AmenityResource;
use App\Models\Amenity;
use App\Support\ApiResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class AmenityController extends Controller
{
    /** Active records only, in display order. */
    public function index(Request $request): JsonResponse
    {
        $items = Amenity::query()->active()->orderBy('sort_order')->orderBy('name')->paginate(ApiResponse::perPage($request, 100, 200));

        return ApiResponse::paginated($items, AmenityResource::class, $request);
    }
}
