<?php

namespace App\Http\Controllers\Api\V1\Admin;

use App\Http\Controllers\Controller;
use App\Http\Resources\VerificationRequestResource;
use App\Models\VerificationDocument;
use App\Models\VerificationRequest;
use App\Services\AuditLogger;
use App\Services\VerificationService;
use App\Support\ApiResponse;
use App\Support\PrivateFile;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * 7.2-E admin verification queue. Staff see and decide only the subjects their permission covers:
 * `users.verify` for students and owners, `properties.verify` for properties.
 */
class VerificationRequestController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        $unknown = array_diff(array_keys((array) $request->query('filter', [])), ['status', 'type', 'subject_type', 'subject_id']);
        if ($unknown !== []) {
            throw ValidationException::withMessages(['filter' => [__('Unknown filter: :name.', ['name' => implode(', ', $unknown)])]]);
        }
        $request->validate([
            'filter.status' => ['nullable', Rule::in(VerificationRequest::STATUSES)],
            'filter.type' => ['nullable', Rule::in(VerificationRequest::TYPES)],
            'filter.subject_type' => ['nullable', 'required_with:filter.subject_id', Rule::in(['user', 'property'])],
            'filter.subject_id' => ['nullable', 'integer', 'min:1'],
        ]);
        $filter = (array) $request->query('filter', []);

        $page = $this->visible($request)
            ->with(['subject', 'submitter', 'reviewer', 'documents'])
            ->when($filter['status'] ?? null, fn (Builder $query, string $status) => $query->where('status', $status))
            ->when($filter['type'] ?? null, fn (Builder $query, string $type) => $query->where('type', $type))
            ->when($filter['subject_type'] ?? null, fn (Builder $query, string $subjectType) => $query->where('subject_type', $subjectType))
            ->when($filter['subject_id'] ?? null, fn (Builder $query, string $subjectId) => $query->where('subject_id', (int) $subjectId))
            ->latest('id')
            ->paginate(ApiResponse::perPage($request));

        return ApiResponse::paginated($page, VerificationRequestResource::class, $request);
    }

    public function show(Request $request, int $verification): VerificationRequestResource
    {
        return new VerificationRequestResource($this->find($request, $verification)->load(['subject', 'submitter', 'reviewer', 'documents']));
    }

    public function approve(Request $request, int $verification, VerificationService $service): VerificationRequestResource
    {
        $data = $request->validate(['note' => ['nullable', 'string', 'max:500']]);

        return $this->decided($service->decide($this->find($request, $verification), $request->user(), 'approved', $data['note'] ?? null));
    }

    public function reject(Request $request, int $verification, VerificationService $service): VerificationRequestResource
    {
        $data = $request->validate(['note' => ['required', 'string', 'max:500']]);

        return $this->decided($service->decide($this->find($request, $verification), $request->user(), 'rejected', $data['note']));
    }

    public function requestInfo(Request $request, int $verification, VerificationService $service): VerificationRequestResource
    {
        $data = $request->validate(['note' => ['required', 'string', 'max:500']]);

        return $this->decided($service->decide($this->find($request, $verification), $request->user(), 'needs_info', $data['note']));
    }

    public function document(Request $request, int $verification, int $document, AuditLogger $audit): StreamedResponse
    {
        $found = $this->find($request, $verification);
        $file = VerificationDocument::query()->where('verification_request_id', $found->id)->findOrFail($document);
        $audit->record('verification.document_downloaded', $found, null, ['document_id' => $file->id], $request->user());

        return PrivateFile::verification($file);
    }

    private function decided(VerificationRequest $request): VerificationRequestResource
    {
        return new VerificationRequestResource($request->load(['subject', 'submitter', 'reviewer', 'documents']));
    }

    /** Requests whose subject type the staff member may verify. */
    private function visible(Request $request): Builder
    {
        $staff = $request->user();
        $types = array_values(array_filter([
            $staff->can('users.verify') ? 'user' : null,
            $staff->can('properties.verify') ? 'property' : null,
        ]));

        return VerificationRequest::query()->whereIn('subject_type', $types);
    }

    private function find(Request $request, int $id): VerificationRequest
    {
        return $this->visible($request)->findOrFail($id);
    }
}
