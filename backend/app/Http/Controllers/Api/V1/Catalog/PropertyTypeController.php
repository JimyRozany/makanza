<?php

namespace App\Http\Controllers\Api\V1\Catalog;

use App\Http\Controllers\Controller;
use App\Http\Resources\PropertyTypeResource;
use App\Models\PropertyType;
use App\Support\ApiResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class PropertyTypeController extends Controller
{
    /** Active records only, in display order. */
    public function index(Request $request): JsonResponse
    {
        $items = PropertyType::query()->active()->orderBy('sort_order')->orderBy('name')->paginate(ApiResponse::perPage($request, 100, 200));

        return ApiResponse::paginated($items, PropertyTypeResource::class, $request);
    }
}
