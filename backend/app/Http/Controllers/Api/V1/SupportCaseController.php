<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Requests\StoreSupportCaseRequest;
use App\Http\Requests\StoreSupportMessageRequest;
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
        $cases = SupportCase::query()
            ->where(function ($query) use ($request): void {
                $query->where('opened_by', $request->user()->id)
                    ->orWhere('against_user_id', $request->user()->id);
            })
            ->with(['opener', 'againstUser', 'assignedTo', 'messages.author', 'attachments'])
            ->orderByDesc('created_at')
            ->paginate(ApiResponse::perPage($request));

        return ApiResponse::paginated($cases, SupportCaseResource::class, $request);
    }

    public function store(StoreSupportCaseRequest $request, SupportCaseService $service): JsonResponse
    {
        $case = $service->create($request->user(), $request->validated());

        return (new SupportCaseResource($case))->response()->setStatusCode(201);
    }

    public function show(Request $request, SupportCase $supportCase, SupportCaseService $service): SupportCaseResource
    {
        if (! $service->canAccess($supportCase, $request->user())) {
            abort(404);
        }

        return new SupportCaseResource($supportCase->load([
            'opener', 'againstUser', 'assignedTo', 'messages.author', 'attachments',
        ]));
    }

    public function message(StoreSupportMessageRequest $request, SupportCase $supportCase, SupportCaseService $service): JsonResponse
    {
        $message = $service->addMessage(
            $supportCase,
            $request->user(),
            $request->validated('body'),
            false,
        );

        return response()->json(['data' => [
            'id' => $message->id,
            'body' => $message->body,
            'is_internal' => false,
            'author' => ['id' => $message->author->id, 'name' => $message->author->name],
            'created_at' => $message->created_at?->toIso8601String(),
        ]], 201);
    }

    public function attachment(Request $request, SupportCase $supportCase, SupportCaseService $service): JsonResponse
    {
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
            'support_case_message_id' => $attachment->support_case_message_id,
            'original_name' => $attachment->original_name,
            'mime_type' => $attachment->mime_type,
            'size_bytes' => $attachment->size_bytes,
            'created_at' => $attachment->created_at?->toIso8601String(),
        ]], 201);
    }

    public function reopen(Request $request, SupportCase $supportCase, SupportCaseService $service): SupportCaseResource
    {
        return new SupportCaseResource($service->reopen($supportCase, $request->user()));
    }

    public function download(Request $request, SupportCaseAttachment $supportAttachment, SupportCaseService $service): StreamedResponse
    {
        $case = $supportAttachment->supportCase;
        if (! $service->canAccess($case, $request->user()) && ! $service->canManageType($case, $request->user())) {
            abort(404);
        }
        return PrivateFile::support($supportAttachment);
    }
}
