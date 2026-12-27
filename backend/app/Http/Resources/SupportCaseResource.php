<?php

namespace App\Http\Resources;

use App\Models\SupportCase;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** @mixin SupportCase */
class SupportCaseResource extends JsonResource
{
    /** @return array<string, mixed> */
    public function toArray(Request $request): array
    {
        $canSeeInternal = $request->user()?->hasPermissionTo(match ($this->type->value) {
            'ticket' => 'tickets.manage',
            'complaint' => 'complaints.manage',
            'dispute' => 'disputes.manage',
        }) === true;

        return [
            'id' => $this->id,
            'reference' => $this->reference,
            'type' => $this->type->value,
            'category' => $this->category,
            'subject' => $this->subject,
            'description' => $this->description,
            'status' => $this->status->value,
            'priority' => $this->priority?->value ?? 'normal',
            'opened_by' => $this->opener ? ['id' => $this->opener->id, 'name' => $this->opener->name] : null,
            'against_user' => $this->againstUser ? ['id' => $this->againstUser->id, 'name' => $this->againstUser->name] : null,
            'rental_id' => $this->rental_id,
            'booking_id' => $this->booking_id,
            'property_id' => $this->property_id,
            'assigned_to' => $this->assignedTo ? ['id' => $this->assignedTo->id, 'name' => $this->assignedTo->name] : null,
            'assigned_at' => $this->assigned_at?->toIso8601String(),
            'resolution_note' => $this->resolution_note,
            'resolved_at' => $this->resolved_at?->toIso8601String(),
            'closed_at' => $this->closed_at?->toIso8601String(),
            'messages' => $this->whenLoaded('messages', fn () => $this->messages
                ->when(! $canSeeInternal, fn ($messages) => $messages->where('is_internal', false))
                ->map(fn ($message) => [
                    'id' => $message->id,
                    'author' => $message->author ? ['id' => $message->author->id, 'name' => $message->author->name] : null,
                    'body' => $message->body,
                    'is_internal' => $canSeeInternal ? $message->is_internal : false,
                    'created_at' => $message->created_at?->toIso8601String(),
                ])->values()),
            'attachments' => $this->whenLoaded('attachments', fn () => $this->attachments->map(fn ($attachment) => [
                'id' => $attachment->id,
                'support_case_message_id' => $attachment->support_case_message_id,
                'original_name' => $attachment->original_name,
                'mime_type' => $attachment->mime_type,
                'size_bytes' => $attachment->size_bytes,
                'created_at' => $attachment->created_at?->toIso8601String(),
            ])->values()),
            'created_at' => $this->created_at?->toIso8601String(),
            'updated_at' => $this->updated_at?->toIso8601String(),
        ];
    }
}
