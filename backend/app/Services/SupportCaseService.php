<?php

namespace App\Services;

use App\Enums\PlanSupportLevel;
use App\Enums\SupportCaseStatus;
use App\Enums\SupportCaseType;
use App\Exceptions\ApiException;
use App\Models\Rental;
use App\Models\SupportCase;
use App\Models\SupportCaseAttachment;
use App\Models\SupportCaseMessage;
use App\Models\User;
use App\Services\Media\ImageProcessor;
use App\Services\Media\InvalidImageException;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

class SupportCaseService
{
    public function __construct(
        private StatusHistoryRecorder $history,
        private AuditLogger $audit,
        private ImageProcessor $images,
        private PlanResolver $plans,
    ) {}

    /** @param array<string,mixed> $data */
    public function create(User $opener, array $data): SupportCase
    {
        return DB::transaction(function () use ($opener, $data): SupportCase {
            $type = SupportCaseType::from((string) $data['type']);
            $againstUserId = isset($data['against_user_id']) ? (int) $data['against_user_id'] : null;
            $rentalId = isset($data['rental_id']) ? (int) $data['rental_id'] : null;

            if ($type === SupportCaseType::Dispute) {
                $rental = Rental::query()->lockForUpdate()->findOrFail($rentalId);
                if (! in_array($opener->id, [$rental->student_id, $rental->owner_id], true)) {
                    throw new ApiException('support_not_allowed', 'Only the rental student or owner can open a dispute.', 403);
                }
                $againstUserId = $opener->id === $rental->student_id
                    ? $rental->owner_id
                    : $rental->student_id;
            } elseif ($againstUserId !== null && ! User::query()->whereKey($againstUserId)->exists()) {
                throw new ApiException('support_target_invalid', 'The selected counterparty does not exist.', 422);
            }

            $case = new SupportCase;
            $case->forceFill([
                'type' => $type,
                'reference' => $this->reference(),
                'opened_by' => $opener->id,
                'against_user_id' => $againstUserId,
                'rental_id' => $rentalId,
                'booking_id' => isset($data['booking_id']) ? (int) $data['booking_id'] : null,
                'property_id' => isset($data['property_id']) ? (int) $data['property_id'] : null,
                'category' => $data['category'] ?? null,
                'subject' => $data['subject'],
                'description' => $data['description'],
                'status' => SupportCaseStatus::Open,
                // Stage R D97: Business/Premium subscribers are flagged priority/premium from their plan.
                'priority' => $this->plans->effectivePlan($opener)?->support_level ?? PlanSupportLevel::Normal,
            ]);
            $case->save();

            $this->history->record($case, null, 'open', $opener->id, 'Support case opened.', 'support_case');
            $this->audit->recordCreated('support_case.created', $case, $opener);

            return $case->refresh()->load(['opener', 'againstUser', 'assignedTo', 'messages.author', 'attachments']);
        });
    }

    public function addMessage(SupportCase $case, User $author, string $body, bool $isInternal = false): SupportCaseMessage
    {
        if (! $this->canAccess($case, $author) && ! $this->canManageType($case, $author)) {
            abort(404);
        }
        if ($isInternal && ! $this->canManageType($case, $author)) {
            throw new ApiException('support_internal_not_allowed', 'Only staff can add internal notes.', 403);
        }

        $message = $case->messages()->create([
            'author_id' => $author->id,
            'body' => $body,
            'is_internal' => $isInternal,
            'created_at' => now(),
        ]);
        $this->audit->record('support_case.message_added', $case, null, [
            'message_id' => $message->id,
            'is_internal' => $isInternal,
        ], $author);

        if ($case->status === SupportCaseStatus::Open && $this->canManageType($case, $author)) {
            $this->changeStatusInternal($case, $author, SupportCaseStatus::InProgress, null);
        }

        return $message->load('author');
    }

    public function upload(SupportCase $case, User $actor, UploadedFile $file, ?int $messageId = null): SupportCaseAttachment
    {
        if (! $this->canAccess($case, $actor) && ! $this->canManageType($case, $actor)) {
            abort(404);
        }

        $disk = (string) config('filesystems.private_disk', 'private');
        if (config('filesystems.disks.'.$disk.'.serve') !== false) {
            throw new ApiException('private_disk_misconfigured', 'The private disk is not configured safely.', 500);
        }
        $maxSize = (int) config('media.max_size_kb', 5120) * 1024;
        if ($file->getSize() !== false && $file->getSize() > $maxSize) {
            throw new ApiException('support_attachment_too_large', 'The attachment is too large.', 422);
        }

        $contents = (string) file_get_contents($file->getRealPath());
        $clientMime = (string) $file->getMimeType();
        $mime = $clientMime;
        $width = null;
        $height = null;

        if (in_array($clientMime, ['image/jpeg', 'image/png', 'image/webp'], true)) {
            try {
                $processed = $this->images->process($contents);
            } catch (InvalidImageException $exception) {
                throw new ApiException('invalid_attachment', $exception->getMessage(), 422);
            }
            $contents = $processed->bytes;
            $mime = $processed->mime;
            $width = $processed->width;
            $height = $processed->height;
            $extension = $processed->extension;
        } elseif ($clientMime === 'application/pdf') {
            if (! str_starts_with(ltrim($contents), '%PDF-')) {
                throw new ApiException('invalid_attachment', 'The PDF file could not be verified.', 422);
            }
            $extension = 'pdf';
        } else {
            throw new ApiException('invalid_attachment_type', 'Only JPEG, PNG, WebP and PDF files are allowed.', 422);
        }

        $path = 'support/'.$case->id.'/'.Str::uuid().'.'.$extension;
        Storage::disk($disk)->put($path, $contents);

        try {
            $attachment = $case->attachments()->create([
                'support_case_message_id' => $messageId,
                'uploaded_by' => $actor->id,
                'disk' => $disk,
                'path' => $path,
                'original_name' => mb_substr($file->getClientOriginalName(), 0, 190),
                'mime_type' => $mime,
                'size_bytes' => strlen($contents),
                'width' => $width,
                'height' => $height,
                'created_at' => now(),
            ]);
            $this->audit->record('support_case.attachment_uploaded', $case, null, [
                'attachment_id' => $attachment->id,
                'mime_type' => $mime,
                'size_bytes' => strlen($contents),
            ], $actor);

            return $attachment;
        } catch (\Throwable $exception) {
            Storage::disk($disk)->delete($path);
            throw $exception;
        }
    }

    public function reopen(SupportCase $case, User $opener): SupportCase
    {
        if ($case->opened_by !== $opener->id || $case->status !== SupportCaseStatus::Resolved) {
            throw new ApiException('invalid_transition', 'Only the opener can reopen a resolved case.', 422);
        }

        return $this->changeStatusInternal($case, $opener, SupportCaseStatus::InProgress, null);
    }

    public function updateStatus(SupportCase $case, User $actor, SupportCaseStatus $to, ?string $note): SupportCase
    {
        if (! $this->canManageType($case, $actor)) {
            abort(403);
        }

        $from = $case->status;
        if ($to === SupportCaseStatus::Resolved) {
            if (! in_array($from, [SupportCaseStatus::Open, SupportCaseStatus::InProgress], true)) {
                throw new ApiException('invalid_transition', 'Only an open or in-progress case can be resolved.', 422);
            }
            if ($case->type === SupportCaseType::Dispute && ! is_string($note)) {
                throw new ApiException('resolution_note_required', 'A resolution note is required for disputes.', 422);
            }
        } elseif ($to === SupportCaseStatus::Closed) {
            if (! in_array($from, [SupportCaseStatus::Open, SupportCaseStatus::InProgress, SupportCaseStatus::Resolved], true)) {
                throw new ApiException('invalid_transition', 'The case is already closed.', 422);
            }
        } elseif ($to === SupportCaseStatus::InProgress) {
            if ($from !== SupportCaseStatus::Open && $from !== SupportCaseStatus::Resolved) {
                throw new ApiException('invalid_transition', 'Invalid support case transition.', 422);
            }
        } elseif ($to === SupportCaseStatus::Open) {
            throw new ApiException('invalid_transition', 'An open status cannot be selected directly.', 422);
        }

        return $this->changeStatusInternal($case, $actor, $to, $note);
    }

    public function assign(SupportCase $case, User $actor, int $assigneeId): SupportCase
    {
        if (! $actor->hasPermissionTo('support.assign')) {
            abort(403);
        }
        $type = $case->type instanceof SupportCaseType
            ? $case->type
            : SupportCaseType::tryFrom((string) $case->getRawOriginal('type'));
        if (! $type) {
            throw new ApiException('support_type_invalid', 'The support case type is invalid.', 422);
        }
        $permission = match ($type) {
            SupportCaseType::Ticket => 'tickets.manage',
            SupportCaseType::Complaint => 'complaints.manage',
            SupportCaseType::Dispute => 'disputes.manage',
        };
        $assignee = User::query()->findOrFail($assigneeId);
        if (! $assignee->hasPermissionTo($permission)) {
            throw new ApiException('support_assignee_invalid', 'The assignee must hold the case type manage permission.', 422);
        }

        $locked = SupportCase::query()->lockForUpdate()->findOrFail($case->id);
        $locked->forceFill([
            'assigned_to' => $assignee->id,
            'assigned_by' => $actor->id,
            'assigned_at' => now(),
        ])->save();
        $this->audit->record('support_case.assigned', $locked, null, ['assigned_to' => $assignee->id], $actor);

        return $locked->refresh()->load([
            'opener', 'againstUser', 'assignedTo', 'messages.author', 'attachments',
        ]);
    }

    public function canAccess(SupportCase $case, User $user): bool
    {
        if ($case->opened_by === $user->id) {
            return true;
        }

        return $case->against_user_id === $user->id;
    }

    public function canManageType(SupportCase $case, User $user): bool
    {
        $permission = match ($case->type) {
            SupportCaseType::Ticket => 'tickets.manage',
            SupportCaseType::Complaint => 'complaints.manage',
            SupportCaseType::Dispute => 'disputes.manage',
        };

        return $user->hasPermissionTo($permission);
    }

    private function changeStatusInternal(SupportCase $case, User $actor, SupportCaseStatus $to, ?string $note): SupportCase
    {
        return DB::transaction(function () use ($case, $actor, $to, $note): SupportCase {
            $locked = SupportCase::query()->lockForUpdate()->findOrFail($case->id);
            $from = $locked->status;
            $locked->forceFill([
                'status' => $to,
                'resolution_note' => $to === SupportCaseStatus::Resolved ? $note : $locked->resolution_note,
                'resolved_at' => $to === SupportCaseStatus::Resolved ? now() : $locked->resolved_at,
                'closed_at' => $to === SupportCaseStatus::Closed ? now() : $locked->closed_at,
            ])->save();

            $this->history->record($locked, $from->value, $to->value, $actor->id,
                $note, 'support_case');
            $this->audit->record('support_case.status_changed', $locked,
                ['status' => $from->value], ['status' => $to->value, 'note' => $note], $actor);

            return $locked->refresh()->load(['opener', 'againstUser', 'assignedTo', 'messages.author', 'attachments']);
        });
    }

    private function reference(): string
    {
        do {
            $reference = 'SC-'.strtoupper(Str::random(8));
        } while (SupportCase::query()->where('reference', $reference)->exists());

        return $reference;
    }
}
