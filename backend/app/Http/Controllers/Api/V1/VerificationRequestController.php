<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Requests\StoreVerificationRequest;
use App\Http\Resources\VerificationRequestResource;
use App\Models\VerificationRequest;
use App\Services\VerificationService;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;

/** `GET/POST /tenant/verification-requests` and `/landlord/verification-requests` (7.2-E): own requests only. */
class VerificationRequestController extends Controller
{
    public function index(Request $request): AnonymousResourceCollection
    {
        $requests = VerificationRequest::query()->where('submitted_by', $request->user()->id)
            ->with(['documents', 'subject'])->latest('id')->get();

        return VerificationRequestResource::collection($requests);
    }

    public function store(StoreVerificationRequest $request, VerificationService $service): VerificationRequestResource
    {
        $created = $service->submit($request->user(), $request->validated('type'), $request->validated('property_id'), $request->file('documents', []));

        return new VerificationRequestResource($created->load(['documents', 'subject']));
    }
}
