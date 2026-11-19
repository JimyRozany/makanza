<?php

namespace App\Http\Controllers\Api\V1\Catalog;

use App\Http\Controllers\Controller;
use App\Http\Resources\NearbyPlaceResource;
use App\Models\NearbyPlace;
use App\Support\ApiResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class NearbyPlaceController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        $request->validate([
            'filter.location_id' => ['nullable', 'integer', 'min:1'],
            'filter.category' => ['nullable', 'string', 'max:50'],
            'filter.q' => ['nullable', 'string', 'max:100'],
        ]);
        $filter = (array) $request->query('filter', []);
        $places = NearbyPlace::query()->active()->with('location')
            ->when($filter['location_id'] ?? null, fn ($query, $id) => $query->where('location_id', $id))
            ->when($filter['category'] ?? null, fn ($query, $category) => $query->where('category', $category))
            ->when($filter['q'] ?? null, fn ($query, $term) => $query->where('name', 'like', '%'.addcslashes($term, '%_\\').'%'))
            ->orderBy('name')->orderBy('id')
            ->paginate(ApiResponse::perPage($request, 100, 200));

        return ApiResponse::paginated($places, NearbyPlaceResource::class, $request);
    }
}
