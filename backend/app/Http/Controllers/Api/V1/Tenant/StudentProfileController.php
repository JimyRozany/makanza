<?php

namespace App\Http\Controllers\Api\V1\Tenant;

use App\Http\Controllers\Controller;
use App\Http\Requests\Tenant\SaveStudentProfileRequest;
use App\Http\Resources\StudentProfileResource;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class StudentProfileController extends Controller
{
    public function show(Request $request): JsonResponse
    {
        $profile = $request->user()->studentProfile()->with(['university', 'faculty'])->first();

        return response()->json(['data' => $profile ? (new StudentProfileResource($profile))->resolve($request) : null]);
    }

    public function update(SaveStudentProfileRequest $request): JsonResponse
    {
        $profile = $request->user()->studentProfile()->firstOrNew();
        $profile->fill($request->validated())->save();

        $resource = new StudentProfileResource($profile->refresh()->load(['university', 'faculty']));

        return response()->json(['data' => $resource->resolve($request)]);
    }
}
