<?php

namespace App\Services;

use App\Enums\MaintenanceRequestStatus;
use App\Enums\RentalStatus;
use App\Exceptions\ApiException;
use App\Models\Bed;
use App\Models\MaintenanceAttachment;
use App\Models\MaintenanceRequest;
use App\Models\MaintenanceComment;
use App\Models\Rental;
use App\Models\Room;
use App\Models\User;
use App\Services\Media\ImageProcessor;
use App\Services\Media\InvalidImageException;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

class MaintenanceService
{
    public function __construct(
        private StatusHistoryRecorder $history,
        private AuditLogger $audit,
        private ImageProcessor $images,
    ) {}

    /** @param array{rental_id:int,category:string,title:string,description:string,room_id?:?int,bed_id?:?int} $data */
    public function create(User $student, array $data): MaintenanceRequest
    {
        return DB::transaction(function () use ($student, $data): MaintenanceRequest {
            $rental = Rental::query()->lockForUpdate()->findOrFail($data['rental_id']);

            if ($rental->student_id !== $student->id || $rental->status !== RentalStatus::Active) {
                throw new ApiException('maintenance_not_allowed', 'Maintenance requests require the requester\'s active rental.', 403);
            }

            $roomId = $data['room_id'] ?? null;
            $bedId = $data['bed_id'] ?? null;

            if ($roomId !== null) {
                $room = Room::query()->findOrFail($roomId);
                if ($room->unit_id !== $rental->unit_id) {
                    throw new ApiException('maintenance_target_invalid', 'The room is not part of this rental.', 422);
                }
            }

            if ($bedId !== null) {
                $bed = Bed::query()->with('room')->findOrFail($bedId);
                if (! $bed->room || $bed->room->unit_id !== $rental->unit_id) {
                    throw new ApiException('maintenance_target_invalid', 'The bed is not part of this rental.', 422);
                }
                if ($roomId !== null && $bed->room_id !== $roomId) {
                    throw new ApiException('maintenance_target_invalid', 'The bed is not in the selected room.', 422);
                }
            }

            $request = new MaintenanceRequest();
            $request->forceFill([
                'rental_id' => $rental->id,
                'student_id' => $student->id,
                'property_id' => $rental->property_id,
                'unit_id' => $rental->unit_id,
                'room_id' => $roomId,
                'bed_id' => $bedId,
                'category' => $data['category'],
                'title' => $data['title'],
                'description' => $data['description'],
                'status' => MaintenanceRequestStatus::Pending,
            ]);
            $request->save();

            $this->history->record($request, null, 'pending', $student->id, 'Maintenance request opened.', 'maintenance_request');
            $this->audit->recordCreated('maintenance_request.created', $request, $student);

            return $request->refresh()->load(['student', 'property', 'assignedTo', 'comments.author', 'attachments']);
        });
    }

    public function comment(MaintenanceRequest $request, User $author, string $body): MaintenanceComment
    {
        $comment = $request->comments()->create([
            'author_id' => $author->id,
            'body' => $body,
        ]);
        $this->audit->record('maintenance_request.comment_added', $request, null, ['comment_id' => $comment->id], $author);

        return $comment->load('author');
    }

    public function upload(MaintenanceRequest $request, User $actor, UploadedFile $file): MaintenanceAttachment
    {
        $disk = (string) config('filesystems.private_disk', 'private');
        if (config('filesystems.disks.'.$disk.'.serve') !== false) {
            throw new ApiException('private_disk_misconfigured', 'The private disk is not configured safely.', 500);
        }

        $maxSize = (int) config('media.max_size_kb', 5120) * 1024;
        if ($file->getSize() !== false && $file->getSize() > $maxSize) {
            throw new ApiException('maintenance_attachment_too_large', 'The attachment is too large.', 422);
        }

        $contents = (string) file_get_contents($file->getRealPath());
        $clientMime = (string) $file->getMimeType();
        $width = null;
        $height = null;
        $mime = $clientMime;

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

        $path = 'maintenance/'.$request->id.'/'.Str::uuid().'.'.$extension;
        Storage::disk($disk)->put($path, $contents);

        try {
            $attachment = $request->attachments()->create([
                'uploaded_by' => $actor->id,
                'disk' => $disk,
                'path' => $path,
                'original_name' => mb_substr($file->getClientOriginalName(), 0, 190),
                'mime_type' => $mime,
                'size_bytes' => strlen($contents),
                'width' => $width,
                'height' => $height,
            ]);
            $this->audit->record('maintenance_request.attachment_uploaded', $request, null, [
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

    public function start(MaintenanceRequest $request, User $actor): MaintenanceRequest
    {
        $this->assertCanManage($request, $actor);
        return $this->transition($request, $actor, 'start');
    }

    public function resolve(MaintenanceRequest $request, User $actor, string $note): MaintenanceRequest
    {
        $this->assertCanManage($request, $actor);
        return $this->transition($request, $actor, 'resolve', $note);
    }

    public function reject(MaintenanceRequest $request, User $actor, string $reason): MaintenanceRequest
    {
        $this->assertCanManage($request, $actor);
        return $this->transition($request, $actor, 'reject', $reason);
    }

    public function assign(MaintenanceRequest $request, User $actor, int $assigneeId): MaintenanceRequest
    {
        if (! in_array($request->status, [MaintenanceRequestStatus::Pending, MaintenanceRequestStatus::InProgress], true)) {
            throw new ApiException('invalid_transition', 'Assignment is allowed only while pending or in progress.', 422);
        }

        $assignee = User::query()->findOrFail($assigneeId);
        $isOwner = $request->property->landlord_id === $assignee->id;
        $canStaffManage = $assignee->hasPermissionTo('maintenance.manage');
        if (! $isOwner && ! $canStaffManage) {
            throw new ApiException('maintenance_assignee_invalid', 'The assignee must be the owner or staff with maintenance.manage.', 422);
        }

        $locked = MaintenanceRequest::query()->lockForUpdate()->findOrFail($request->id);
        $locked->forceFill([
            'assigned_to' => $assignee->id,
            'assigned_by' => $actor->id,
            'assigned_at' => now(),
        ])->save();
        $this->audit->record('maintenance_request.assigned', $locked, null, [
            'assigned_to' => $assignee->id,
        ], $actor);

        return $locked->refresh()->load(['student', 'property', 'assignedTo', 'comments.author', 'attachments']);
    }

    private function transition(MaintenanceRequest $request, User $actor, string $action, ?string $text = null): MaintenanceRequest
    {
        return DB::transaction(function () use ($request, $actor, $action, $text): MaintenanceRequest {
            $locked = MaintenanceRequest::query()->lockForUpdate()->findOrFail($request->id);
            $from = $locked->status;

            if ($action === 'start') {
                if ($from !== MaintenanceRequestStatus::Pending) {
                    throw new ApiException('invalid_transition', 'Only a pending request can be started.', 422);
                }
                $to = MaintenanceRequestStatus::InProgress;
            } elseif ($action === 'resolve') {
                if ($from !== MaintenanceRequestStatus::InProgress) {
                    throw new ApiException('invalid_transition', 'Only an in-progress request can be resolved.', 422);
                }
                $locked->forceFill(['resolution_note' => $text, 'resolved_at' => now()]);
                $to = MaintenanceRequestStatus::Resolved;
            } else {
                if (! in_array($from, [MaintenanceRequestStatus::Pending, MaintenanceRequestStatus::InProgress], true)) {
                    throw new ApiException('invalid_transition', 'Terminal maintenance requests cannot be rejected.', 422);
                }
                $locked->forceFill(['rejection_reason' => $text]);
                $to = MaintenanceRequestStatus::Rejected;
            }

            $locked->forceFill(['status' => $to])->save();
            $this->history->record($locked, $from->value, $to->value, $actor->id,
                $action === 'resolve' ? $text : ($action === 'reject' ? $text : 'Maintenance started.'));
            $this->audit->record('maintenance_request.'.$action, $locked,
                ['status' => $from->value], ['status' => $to->value, 'note' => $text], $actor);

            return $locked->refresh()->load(['student', 'property', 'assignedTo', 'comments.author', 'attachments']);
        });
    }

    private function assertCanManage(MaintenanceRequest $request, User $actor): void
    {
        $can = $actor->hasPermissionTo('maintenance.manage')
            || $request->property->landlord_id === $actor->id
            || $request->assigned_to === $actor->id;

        if (! $can) {
            abort(403);
        }
    }
}
