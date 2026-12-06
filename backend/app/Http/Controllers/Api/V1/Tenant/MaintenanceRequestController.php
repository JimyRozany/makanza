<?php

namespace App\Http\Controllers\Api\V1\Tenant;

use App\Http\Controllers\Controller;
use App\Http\Requests\StoreMaintenanceCommentRequest;
use App\Http\Requests\StoreMaintenanceRequest;
use App\Http\Resources\MaintenanceAttachmentResource;
use App\Http\Resources\MaintenanceRequestResource;
use App\Models\MaintenanceAttachment;
use App\Models\MaintenanceRequest;
use App\Services\MaintenanceService;
use App\Support\ApiResponse;
use App\Support\PrivateFile;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\StreamedResponse;

class MaintenanceRequestController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        $request->validate([
            'filter.status' => ['nullable', 'in:pending,in_progress,resolved,rejected'],
            'filter.category' => ['nullable', 'string', 'max:30'],
        ]);
        $filter = (array) $request->query('filter', []);

        $requests = MaintenanceRequest::query()
            ->where('student_id', $request->user()->id)
            ->with(['student', 'property', 'assignedTo', 'comments.author', 'attachments'])
            ->when($filter['status'] ?? null, fn ($query, $status) => $query->where('status', $status))
            ->when($filter['category'] ?? null, fn ($query, $category) => $query->where('category', $category))
            ->orderByDesc('created_at')
            ->paginate(ApiResponse::perPage($request));

        return ApiResponse::paginated($requests, MaintenanceRequestResource::class, $request);
    }

    public function store(StoreMaintenanceRequest $request, MaintenanceService $service): JsonResponse
    {
        $maintenance = $service->create($request->user(), $request->validated());

        return (new MaintenanceRequestResource($maintenance))->response()->setStatusCode(201);
    }

    public function show(MaintenanceRequest $tenantMaintenance): MaintenanceRequestResource
    {
        return new MaintenanceRequestResource($tenantMaintenance->load([
            'student', 'property', 'assignedTo', 'comments.author', 'attachments',
        ]));
    }

    public function comment(StoreMaintenanceCommentRequest $request, MaintenanceRequest $tenantMaintenance, MaintenanceService $service): JsonResponse
    {
        $comment = $service->comment($tenantMaintenance, $request->user(), $request->validated('body'));

        return response()->json(['data' => [
            'id' => $comment->id,
            'body' => $comment->body,
            'author' => ['id' => $comment->author->id, 'name' => $comment->author->name],
            'created_at' => $comment->created_at?->toIso8601String(),
        ]], 201);
    }

    public function attachment(Request $request, MaintenanceRequest $tenantMaintenance, MaintenanceService $service): JsonResponse
    {
        $request->validate(['file' => ['required', 'file']]);
        $attachment = $service->upload($tenantMaintenance, $request->user(), $request->file('file'));

        return (new MaintenanceAttachmentResource($attachment))->response()->setStatusCode(201);
    }

    public function download(MaintenanceAttachment $tenantMaintenanceAttachment): StreamedResponse
    {
        return PrivateFile::maintenance($tenantMaintenanceAttachment);
    }
}
