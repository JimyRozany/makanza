<?php

namespace App\Http\Controllers\Api\V1\Admin;

use App\Enums\SupportCaseStatus;
use App\Http\Controllers\Controller;
use App\Http\Requests\AssignSupportCaseRequest;
use App\Http\Requests\StoreSupportMessageRequest;
use App\Http\Requests\UpdateSupportStatusRequest;
use App\Http\Resources\SupportCaseResource;
use App\Models\SupportCase;
use App\Models\SupportCaseAttachment;
use App\Services\SupportCaseService;
use App\Support\ApiResponse;
use App\Support\PrivateFile;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\StreamedResponse;

class SupportCaseController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        $request->validate([
            'filter.type' => ['nullable', 'in:ticket,complaint,dispute'],
            'filter.status' => ['nullable', 'in:open,in_progress,resolved,closed'],
            'filter.assigned_to' => ['nullable', 'integer', 'min:1'],
        ]);
        $filter = (array) $request->query('filter', []);

        $cases = SupportCase::query()
            ->with(['opener', 'againstUser', 'assignedTo', 'messages.author', 'attachments'])
            ->where(function ($query) use ($request): void {
                $visible = [];
                if ($request->user()->hasPermissionTo('tickets.view')) $visible[] = 'ticket';
                if ($request->user()->hasPermissionTo('complaints.view')) $visible[] = 'complaint';
                if ($request->user()->hasPermissionTo('disputes.view')) $visible[] = 'dispute';
                $query->whereIn('type', $visible ?: ['__none__']);
            })
            ->when($filter['type'] ?? null, fn ($query, $type) => $query->where('type', $type))
            ->when($filter['status'] ?? null, fn ($query, $status) => $query->where('status', $status))
            ->when($filter['assigned_to'] ?? null, fn ($query, $assigneeId) => $query->where('assigned_to', $assigneeId))
            ->orderByDesc('created_at')
            ->paginate(ApiResponse::perPage($request));

        return ApiResponse::paginated($cases, SupportCaseResource::class, $request);
    }

    public function show(Request $request, SupportCase $supportCase): SupportCaseResource
    {
        $permission = match ($supportCase->type) {
            \App\Enums\SupportCaseType::Ticket => 'tickets.view',
            \App\Enums\SupportCaseType::Complaint => 'complaints.view',
            \App\Enums\SupportCaseType::Dispute => 'disputes.view',
        };
        if (! $request->user()->hasPermissionTo($permission)) {
            abort(403);
        }
        return new SupportCaseResource($supportCase->load([
            'opener', 'againstUser', 'assignedTo', 'messages.author', 'attachments',
        ]));
    }

    public function message(StoreSupportMessageRequest $request, SupportCaseService $service): JsonResponse
    {
        $supportCase = SupportCase::query()->findOrFail((int) $request->route('supportCaseId'));
        $message = $service->addMessage(
            $supportCase,
            $request->user(),
            $request->validated('body'),
            (bool) $request->boolean('is_internal'),
        );

        return response()->json(['data' => [
            'id' => $message->id,
            'body' => $message->body,
            'is_internal' => $message->is_internal,
            'author' => ['id' => $message->author->id, 'name' => $message->author->name],
            'created_at' => $message->created_at?->toIso8601String(),
        ]], 201);
    }

    public function status(UpdateSupportStatusRequest $request, SupportCaseService $service): SupportCaseResource
    {
        $supportCase = SupportCase::query()->findOrFail((int) $request->route('supportCaseId'));
        $status = SupportCaseStatus::from($request->validated('status'));

        return new SupportCaseResource($service->updateStatus(
            $supportCase,
            $request->user(),
            $status,
            $request->validated('note'),
        ));
    }

    public function assign(AssignSupportCaseRequest $request, SupportCaseService $service): SupportCaseResource
    {
        $supportCaseId = (int) $request->route('supportCaseId');
        $supportCase = SupportCase::query()->findOrFail($supportCaseId);
        return new SupportCaseResource($service->assign(
            $supportCase,
            $request->user(),
            $request->validated('assignee_id'),
        ));
    }

    public function attachment(Request $request, SupportCaseService $service): JsonResponse
    {
        $supportCase = SupportCase::query()->findOrFail((int) $request->route('supportCaseId'));
        $request->validate([
            'file' => ['required', 'file'],
            'support_case_message_id' => ['nullable', 'integer', 'min:1'],
        ]);
        $attachment = $service->upload(
            $supportCase,
            $request->user(),
            $request->file('file'),
            $request->integer('support_case_message_id') ?: null,
        );

        return response()->json(['data' => [
            'id' => $attachment->id,
            'original_name' => $attachment->original_name,
            'mime_type' => $attachment->mime_type,
            'size_bytes' => $attachment->size_bytes,
            'created_at' => $attachment->created_at?->toIso8601String(),
        ]], 201);
    }

    public function download(Request $request, SupportCaseAttachment $supportAttachment): StreamedResponse
    {
        $permission = match ($supportAttachment->supportCase->type) {
            \App\Enums\SupportCaseType::Ticket => 'tickets.view',
            \App\Enums\SupportCaseType::Complaint => 'complaints.view',
            \App\Enums\SupportCaseType::Dispute => 'disputes.view',
        };
        if (! $request->user()->hasPermissionTo($permission)) {
            abort(403);
        }
        return PrivateFile::support($supportAttachment);
    }
}
