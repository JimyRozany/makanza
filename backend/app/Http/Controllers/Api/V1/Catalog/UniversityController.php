<?php

namespace App\Http\Controllers\Api\V1\Catalog;

use App\Http\Controllers\Controller;
use App\Http\Resources\UniversityResource;
use App\Models\University;
use App\Support\ApiResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class UniversityController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        $request->validate([
            'filter.location_id' => ['nullable', 'integer', 'min:1'],
            'filter.q' => ['nullable', 'string', 'max:100'],
        ]);
        $filter = (array) $request->query('filter', []);
        $universities = University::query()->active()->with('location')
            ->when($filter['location_id'] ?? null, fn ($query, $id) => $query->where('location_id', $id))
            ->when($filter['q'] ?? null, fn ($query, $term) => $query->where('name', 'like', '%'.addcslashes($term, '%_\\').'%'))
            ->orderBy('name')->orderBy('id')
            ->paginate(ApiResponse::perPage($request, 100, 200));

        return ApiResponse::paginated($universities, UniversityResource::class, $request);
    }

    public function show(int $id): UniversityResource
    {
        $university = University::query()->active()->with([
            'location',
            'faculties' => fn ($query) => $query->active()->orderBy('name')->orderBy('id'),
        ])->findOrFail($id);

        return new UniversityResource($university);
    }
}
