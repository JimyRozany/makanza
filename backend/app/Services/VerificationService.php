<?php

namespace App\Services;

use App\Enums\LandlordVerificationStatus;
use App\Enums\StudentVerificationStatus;
use App\Exceptions\ApiException;
use App\Models\LandlordProfile;
use App\Models\Property;
use App\Models\StudentProfile;
use App\Models\User;
use App\Models\VerificationDocument;
use App\Models\VerificationRequest;
use App\Services\Media\ImageProcessor;
use App\Services\Media\InvalidImageException;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

/**
 * Verification workflow (7.2-E, D37): students (`student`) and owners (`owner_identity`,
 * `property_ownership`) submit private documents; staff with `users.verify` / `properties.verify`
 * approve, reject or ask for more information. The outcome is mirrored into the student or owner
 * profile; a property counts as verified when its latest ownership request is approved (owner decision).
 */
class VerificationService
{
    public function __construct(
        private ImageProcessor $images,
        private StatusHistoryRecorder $historyRecorder,
        private AuditLogger $auditLogger,
    ) {}

    /** @param list<UploadedFile> $files */
    public function submit(User $actor, string $type, ?int $propertyId, array $files): VerificationRequest
    {
        [$subjectType, $subjectId] = $this->subjectFor($actor, $type, $propertyId);
        $stored = [];

        try {
            return DB::transaction(function () use ($actor, $type, $subjectType, $subjectId, $files, &$stored): VerificationRequest {
                // Lock the subject row so two submissions cannot both pass the "one pending" check.
                ($subjectType === 'property' ? Property::query() : User::query())->lockForUpdate()->findOrFail($subjectId);

                $open = VerificationRequest::query()->where(['subject_type' => $subjectType, 'subject_id' => $subjectId, 'type' => $type])
                    ->latest('id')->first();
                if ($open?->status === 'pending') {
                    throw new ApiException('verification_already_pending', 'A verification request is already waiting for review.', 409);
                }
                if ($open?->status === 'approved') {
                    throw new ApiException('already_verified', 'This is already verified.', 409);
                }

                $request = VerificationRequest::query()->create([
                    'subject_type' => $subjectType, 'subject_id' => $subjectId, 'type' => $type,
                    'status' => 'pending', 'submitted_by' => $actor->id,
                ]);
                foreach ($files as $file) {
                    $stored[] = $this->storeDocument($request, $actor, $file);
                }
                $this->mirror($request, 'pending');
                $this->historyRecorder->record($request, null, 'pending', $actor->id);
                $this->auditLogger->record('verification.submitted', $request, null, ['type' => $type, 'documents' => count($files)], $actor);

                return $request->load('documents');
            });
        } catch (\Throwable $exception) {
            foreach ($stored as $document) {
                Storage::disk($document->disk)->delete($document->path);
            }
            throw $exception;
        }
    }

    public function decide(VerificationRequest $request, User $actor, string $decision, ?string $note): VerificationRequest
    {
        return DB::transaction(function () use ($request, $actor, $decision, $note): VerificationRequest {
            $locked = VerificationRequest::query()->lockForUpdate()->findOrFail($request->id);
            if ($locked->status !== 'pending') {
                throw new ApiException('verification_not_pending', 'Only a pending request can be decided.', 409);
            }

            $locked->forceFill(['status' => $decision, 'reviewed_by' => $actor->id, 'reviewed_at' => now(), 'review_note' => $note])->save();
            $this->mirror($locked, $decision);
            $this->historyRecorder->record($locked, 'pending', $decision, $actor->id, $note);
            $action = ['approved' => 'verification.approved', 'rejected' => 'verification.rejected', 'needs_info' => 'verification.info_requested'][$decision];
            $this->auditLogger->record($action, $locked, ['status' => 'pending'], array_filter(['status' => $decision, 'note' => $note]), $actor);

            return $locked;
        });
    }

    /** Removes the files and rows of every document a user submitted (anonymization, D78). */
    public function purgeDocumentsOf(User $user): int
    {
        $documents = VerificationDocument::query()
            ->whereIn('verification_request_id', VerificationRequest::query()->where('submitted_by', $user->id)->select('id'))
            ->get();
        foreach ($documents as $document) {
            Storage::disk($document->disk)->delete($document->path);
            $document->delete();
        }

        return $documents->count();
    }

    /** @return array{0: string, 1: int} */
    private function subjectFor(User $actor, string $type, ?int $propertyId): array
    {
        if ($type === 'student') {
            if (! StudentProfile::query()->where('user_id', $actor->id)->exists()) {
                throw new ApiException('student_profile_missing', 'Complete your student profile first.', 422);
            }

            return ['user', $actor->id];
        }
        if ($type === 'owner_identity') {
            return ['user', $actor->id];
        }

        $property = Property::query()->where('landlord_id', $actor->id)->find($propertyId);
        if (! $property) {
            throw new ApiException('property_not_found', 'Property not found.', 404);
        }

        return ['property', $property->id];
    }

    /** Mirrors the request outcome into the student or owner profile (`needs_info` keeps them pending). */
    private function mirror(VerificationRequest $request, string $status): void
    {
        $profileStatus = ['pending' => 'pending', 'needs_info' => 'pending', 'approved' => 'verified', 'rejected' => 'rejected'][$status];

        if ($request->type === 'student') {
            StudentProfile::query()->where('user_id', $request->subject_id)->update([
                'verification_status' => StudentVerificationStatus::from($profileStatus)->value,
                'verified_at' => $profileStatus === 'verified' ? now() : null,
            ]);
        } elseif ($request->type === 'owner_identity') {
            LandlordProfile::query()->where('user_id', $request->subject_id)
                ->update(['verification_status' => LandlordVerificationStatus::from($profileStatus)->value]);
        }
    }

    private function storeDocument(VerificationRequest $request, User $actor, UploadedFile $file): VerificationDocument
    {
        $disk = (string) config('filesystems.private_disk', 'private');
        if (config('filesystems.disks.'.$disk.'.serve') !== false) {
            throw new ApiException('private_disk_misconfigured', 'The private disk is not configured safely.', 500);
        }

        $contents = (string) file_get_contents($file->getRealPath());
        $clientMime = (string) $file->getMimeType();
        if (in_array($clientMime, ['image/jpeg', 'image/png'], true)) {
            try {
                $processed = $this->images->process($contents);
            } catch (InvalidImageException $exception) {
                throw new ApiException('invalid_document', $exception->getMessage(), 422);
            }
            [$contents, $mime, $extension] = [$processed->bytes, $processed->mime, $processed->extension];
        } elseif ($clientMime === 'application/pdf' && str_starts_with(ltrim($contents), '%PDF-')) {
            [$mime, $extension] = ['application/pdf', 'pdf'];
        } else {
            throw new ApiException('invalid_document', 'Only PDF, JPEG and PNG files are allowed.', 422);
        }

        $path = 'verification/'.$request->id.'/'.Str::uuid().'.'.$extension;
        Storage::disk($disk)->put($path, $contents);

        try {
            return $request->documents()->create([
                'uploaded_by' => $actor->id, 'disk' => $disk, 'path' => $path,
                'original_name' => mb_substr($file->getClientOriginalName(), 0, 190),
                'mime_type' => $mime, 'size_bytes' => strlen($contents), 'sha256' => hash('sha256', $contents),
                'created_at' => now(),
            ]);
        } catch (\Throwable $exception) {
            Storage::disk($disk)->delete($path);
            throw $exception;
        }
    }
}
