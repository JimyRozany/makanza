<?php

namespace App\Http\Controllers\Api\V1\Landlord;

use App\Http\Controllers\Controller;
use App\Http\Requests\AssignMaintenanceRequest;
use App\Http\Requests\RejectMaintenanceRequest;
use App\Http\Requests\ResolveMaintenanceRequest;
use App\Http\Requests\StoreMaintenanceCommentRequest;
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
            ->whereHas('property', fn ($query) => $query->where('landlord_id', $request->user()->id))
            ->with(['student', 'property', 'assignedTo', 'comments.author', 'attachments'])
            ->when($filter['status'] ?? null, fn ($query, $status) => $query->where('status', $status))
            ->when($filter['category'] ?? null, fn ($query, $category) => $query->where('category', $category))
            ->orderByDesc('created_at')
            ->paginate(ApiResponse::perPage($request));

        return ApiResponse::paginated($requests, MaintenanceRequestResource::class, $request);
    }

    public function show(MaintenanceRequest $landlordMaintenance): MaintenanceRequestResource
    {
        return new MaintenanceRequestResource($landlordMaintenance->load([
            'student', 'property', 'assignedTo', 'comments.author', 'attachments',
        ]));
    }

    public function start(Request $request, MaintenanceRequest $landlordMaintenance, MaintenanceService $service): MaintenanceRequestResource
    {
        return new MaintenanceRequestResource($service->start($landlordMaintenance, $request->user()));
    }

    public function resolve(ResolveMaintenanceRequest $request, MaintenanceRequest $landlordMaintenance, MaintenanceService $service): MaintenanceRequestResource
    {
        return new MaintenanceRequestResource($service->resolve(
            $landlordMaintenance,
            $request->user(),
            $request->validated('note'),
        ));
    }

    public function reject(RejectMaintenanceRequest $request, MaintenanceRequest $landlordMaintenance, MaintenanceService $service): MaintenanceRequestResource
    {
        return new MaintenanceRequestResource($service->reject(
            $landlordMaintenance,
            $request->user(),
            $request->validated('reason'),
        ));
    }

    public function assign(AssignMaintenanceRequest $request, MaintenanceRequest $landlordMaintenance, MaintenanceService $service): MaintenanceRequestResource
    {
        return new MaintenanceRequestResource($service->assign(
            $landlordMaintenance,
            $request->user(),
            $request->validated('assignee_id'),
        ));
    }

    public function comment(StoreMaintenanceCommentRequest $request, MaintenanceRequest $landlordMaintenance, MaintenanceService $service): JsonResponse
    {
        $comment = $service->comment($landlordMaintenance, $request->user(), $request->validated('body'));
        return response()->json(['data' => [
            'id' => $comment->id,
            'body' => $comment->body,
            'author' => ['id' => $comment->author->id, 'name' => $comment->author->name],
            'created_at' => $comment->created_at?->toIso8601String(),
        ]], 201);
    }

    public function attachment(Request $request, MaintenanceRequest $landlordMaintenance, MaintenanceService $service): JsonResponse
    {
        $request->validate(['file' => ['required', 'file']]);
        $attachment = $service->upload($landlordMaintenance, $request->user(), $request->file('file'));

        return (new MaintenanceAttachmentResource($attachment))->response()->setStatusCode(201);
    }

    public function download(MaintenanceAttachment $landlordMaintenanceAttachment): StreamedResponse
    {
        return PrivateFile::maintenance($landlordMaintenanceAttachment);
    }
}
