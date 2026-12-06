<?php

namespace App\Http\Controllers\Api\V1\Admin;

use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\StoreBroadcastRequest;
use App\Http\Resources\NotificationBroadcastResource;
use App\Http\Resources\NotificationDeliveryResource;
use App\Jobs\SendNotificationBroadcast;
use App\Models\NotificationBroadcast;
use App\Services\NotificationBroadcastService;
use App\Support\ApiResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/** `notifications.view` (read) / `notifications.send` (create, cancel). */
class NotificationBroadcastController extends Controller
{
    public function __construct(private NotificationBroadcastService $broadcasts) {}

    public function index(Request $request): JsonResponse
    {
        $request->validate(['filter.status' => ['nullable', Rule::in(['draft', 'scheduled', 'queued', 'sending', 'sent', 'failed', 'cancelled'])]]);
        $page = NotificationBroadcast::query()
            ->when(((array) $request->query('filter', []))['status'] ?? null, fn ($q, $v) => $q->where('status', $v))
            ->orderByDesc('id')->paginate(ApiResponse::perPage($request));

        return ApiResponse::paginated($page, NotificationBroadcastResource::class, $request);
    }

    public function show(NotificationBroadcast $broadcast): NotificationBroadcastResource
    {
        return new NotificationBroadcastResource($broadcast);
    }

    public function deliveries(Request $request, NotificationBroadcast $broadcast): JsonResponse
    {
        $request->validate(['filter.status' => ['nullable', Rule::in(['queued', 'sent', 'failed', 'skipped'])]]);
        $page = $broadcast->deliveries()
            ->when(((array) $request->query('filter', []))['status'] ?? null, fn ($q, $v) => $q->where('status', $v))
            ->orderBy('id')->paginate(ApiResponse::perPage($request, 50, 100));

        return ApiResponse::paginated($page, NotificationDeliveryResource::class, $request);
    }

    public function store(StoreBroadcastRequest $request): JsonResponse
    {
        $broadcast = $this->broadcasts->create($request->user(), $request->validated());
        if ($broadcast->status === 'queued') {
            SendNotificationBroadcast::dispatch($broadcast->id)->afterCommit();
        } // scheduled broadcasts are picked up by `notifications:dispatch-scheduled`

        return (new NotificationBroadcastResource($broadcast->refresh()))->response()->setStatusCode(202);
    }

    public function cancel(Request $request, NotificationBroadcast $broadcast): NotificationBroadcastResource
    {
        return new NotificationBroadcastResource($this->broadcasts->cancel($broadcast, $request->user()));
    }
}
