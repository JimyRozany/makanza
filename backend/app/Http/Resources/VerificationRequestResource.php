<?php

namespace App\Http\Resources;

use App\Models\Property;
use App\Models\User;
use App\Models\VerificationDocument;
use App\Models\VerificationRequest;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** @mixin VerificationRequest */
class VerificationRequestResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        $subject = $this->relationLoaded('subject') ? $this->subject : null;

        return [
            'id' => $this->id,
            'type' => $this->type,
            'status' => $this->status,
            'subject' => [
                'type' => $this->subject_type,
                'id' => $this->subject_id,
                'name' => $subject instanceof User ? $subject->name : ($subject instanceof Property ? $subject->title : null),
            ],
            'submitted_by' => $this->whenLoaded('submitter', fn () => ['id' => $this->submitter->id, 'name' => $this->submitter->name, 'email' => $this->submitter->email]),
            'reviewed_by' => $this->whenLoaded('reviewer', fn () => $this->reviewer ? ['id' => $this->reviewer->id, 'name' => $this->reviewer->name] : null),
            'reviewed_at' => $this->reviewed_at?->toIso8601String(),
            'review_note' => $this->review_note,
            'created_at' => $this->created_at?->toIso8601String(),
            'documents' => $this->whenLoaded('documents', fn () => $this->documents->map(fn (VerificationDocument $document): array => [
                'id' => $document->id,
                'original_name' => $document->original_name,
                'mime_type' => $document->mime_type,
                'size_bytes' => $document->size_bytes,
                'created_at' => $document->created_at?->toIso8601String(),
            ])->values()),
        ];
    }
}
