<?php

namespace App\Http\Controllers\Api\V1\Admin;

use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\SaveUniversityRequest;
use App\Http\Resources\Admin\UniversityResource;
use App\Models\University;
use App\Services\AuditLogger;
use App\Support\ApiResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/** Permission `universities.manage` (route middleware). Reference data is deactivated, never deleted. */
class UniversityController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        $request->validate([
            'filter.location_id' => ['nullable', 'integer', 'min:1'],
            'filter.is_active' => ['nullable', 'boolean'],
            'filter.q' => ['nullable', 'string', 'max:100'],
        ]);
        $filter = (array) $request->query('filter', []);
        $universities = University::query()->with('location')
            ->when($filter['location_id'] ?? null, fn ($query, $id) => $query->where('location_id', $id))
            ->when(isset($filter['is_active']), fn ($query) => $query->where('is_active', filter_var($filter['is_active'], FILTER_VALIDATE_BOOLEAN)))
            ->when($filter['q'] ?? null, fn ($query, $term) => $query->where('name', 'like', '%'.addcslashes($term, '%_\\').'%'))
            ->orderBy('name')->orderBy('id')
            ->paginate(ApiResponse::perPage($request, 50, 200));

        return ApiResponse::paginated($universities, UniversityResource::class, $request);
    }

    public function show(University $university): UniversityResource
    {
        return new UniversityResource($university->load('location'));
    }

    public function store(SaveUniversityRequest $request, AuditLogger $audit): JsonResponse
    {
        $university = University::query()->create($request->validated());
        $audit->recordCreated('university.created', $university, $request->user());

        return (new UniversityResource($university->refresh()->load('location')))->response()->setStatusCode(201);
    }

    public function update(SaveUniversityRequest $request, University $university, AuditLogger $audit): UniversityResource
    {
        $old = $university->attributesToArray();
        $university->update($request->validated());
        $audit->recordUpdated('university.updated', $university, $old, $request->user());

        return new UniversityResource($university->refresh()->load('location'));
    }
}
