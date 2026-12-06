<?php

namespace App\Http\Resources;

use App\Models\MaintenanceRequest;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** @mixin MaintenanceRequest */
class MaintenanceRequestResource extends JsonResource
{
    /** @return array<string, mixed> */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'rental_id' => $this->rental_id,
            'property_id' => $this->property_id,
            'unit_id' => $this->unit_id,
            'room_id' => $this->room_id,
            'bed_id' => $this->bed_id,
            'student' => $this->student ? ['id' => $this->student->id, 'name' => $this->student->name] : null,
            'category' => $this->category,
            'title' => $this->title,
            'description' => $this->description,
            'status' => $this->status->value,
            'assigned_to' => $this->assignedTo ? ['id' => $this->assignedTo->id, 'name' => $this->assignedTo->name] : null,
            'assigned_at' => $this->assigned_at?->toIso8601String(),
            'resolution_note' => $this->resolution_note,
            'rejection_reason' => $this->rejection_reason,
            'resolved_at' => $this->resolved_at?->toIso8601String(),
            'comments' => $this->whenLoaded('comments', fn () => $this->comments->map(fn ($comment) => [
                'id' => $comment->id,
                'author' => $comment->author ? ['id' => $comment->author->id, 'name' => $comment->author->name] : null,
                'body' => $comment->body,
                'created_at' => $comment->created_at?->toIso8601String(),
            ])->values()),
            'attachments' => $this->whenLoaded('attachments', fn () => $this->attachments->map(fn ($attachment) => [
                'id' => $attachment->id,
                'original_name' => $attachment->original_name,
                'mime_type' => $attachment->mime_type,
                'size_bytes' => $attachment->size_bytes,
                'width' => $attachment->width,
                'height' => $attachment->height,
                'created_at' => $attachment->created_at?->toIso8601String(),
            ])->values()),
            'created_at' => $this->created_at?->toIso8601String(),
            'updated_at' => $this->updated_at?->toIso8601String(),
        ];
    }
}
