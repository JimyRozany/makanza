<?php

namespace App\Http\Controllers\Api\V1\Admin;

use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\SaveFacultyRequest;
use App\Http\Resources\Admin\FacultyResource;
use App\Models\Faculty;
use App\Models\University;
use App\Services\AuditLogger;
use App\Support\ApiResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/** Permission `universities.manage` (route middleware). Faculties are deactivated, never deleted. */
class FacultyController extends Controller
{
    public function index(University $university, Request $request): JsonResponse
    {
        $request->validate(['filter.is_active' => ['nullable', 'boolean'], 'filter.q' => ['nullable', 'string', 'max:100']]);
        $filter = (array) $request->query('filter', []);
        $faculties = $university->faculties()
            ->when(isset($filter['is_active']), fn ($query) => $query->where('is_active', filter_var($filter['is_active'], FILTER_VALIDATE_BOOLEAN)))
            ->when($filter['q'] ?? null, fn ($query, $term) => $query->where('name', 'like', '%'.addcslashes($term, '%_\\').'%'))
            ->orderBy('name')->orderBy('id')
            ->paginate(ApiResponse::perPage($request, 50, 200));

        return ApiResponse::paginated($faculties, FacultyResource::class, $request);
    }

    public function store(University $university, SaveFacultyRequest $request, AuditLogger $audit): JsonResponse
    {
        $faculty = $university->faculties()->create($request->validated());
        $audit->recordCreated('faculty.created', $faculty, $request->user());

        return (new FacultyResource($faculty->refresh()))->response()->setStatusCode(201);
    }

    public function show(Faculty $faculty): FacultyResource
    {
        return new FacultyResource($faculty);
    }

    public function update(SaveFacultyRequest $request, Faculty $faculty, AuditLogger $audit): FacultyResource
    {
        $old = $faculty->attributesToArray();
        $faculty->update($request->validated());
        $audit->recordUpdated('faculty.updated', $faculty, $old, $request->user());

        return new FacultyResource($faculty->refresh());
    }
}
