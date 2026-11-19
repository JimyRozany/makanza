<?php

namespace App\Http\Controllers\Api\V1\Catalog;

use App\Http\Controllers\Controller;
use App\Http\Resources\FacultyResource;
use App\Models\Faculty;
use App\Support\ApiResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class FacultyController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'filter.university_id' => ['required', 'integer', 'exists:universities,id'],
            'filter.q' => ['nullable', 'string', 'max:100'],
        ]);
        $filter = $validated['filter'];
        $faculties = Faculty::query()->active()
            ->where('university_id', $filter['university_id'])
            ->whereHas('university', fn ($query) => $query->active())
            ->when($filter['q'] ?? null, fn ($query, $term) => $query->where('name', 'like', '%'.addcslashes($term, '%_\\').'%'))
            ->orderBy('name')->orderBy('id')
            ->paginate(ApiResponse::perPage($request, 100, 200));

        return ApiResponse::paginated($faculties, FacultyResource::class, $request);
    }
}
