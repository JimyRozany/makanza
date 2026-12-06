<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Requests\StoreDeviceTokenRequest;
use App\Http\Resources\DeviceTokenResource;
use App\Models\DeviceToken;
use App\Services\DeviceTokenService;
use App\Support\ApiResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;

/** Phase 6.3 — any authenticated user manages only their own devices (API contract for the mobile app). */
class DeviceTokenController extends Controller
{
    public function __construct(private DeviceTokenService $devices) {}

    public function index(Request $request): JsonResponse
    {
        $page = DeviceToken::query()->where('user_id', $request->user()->id)->active()
            ->orderByDesc('id')->paginate(ApiResponse::perPage($request));

        return ApiResponse::paginated($page, DeviceTokenResource::class, $request);
    }

    public function store(StoreDeviceTokenRequest $request): JsonResponse
    {
        [$device, $created] = $this->devices->register($request->user(), $request->validated());

        return (new DeviceTokenResource($device))->response()->setStatusCode($created ? 201 : 200);
    }

    public function destroy(DeviceToken $myDevice): Response
    {
        $this->devices->revoke($myDevice);

        return response()->noContent();
    }
}
