<?php

namespace App\Http\Resources;

use App\Models\NotificationBroadcast;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** @mixin NotificationBroadcast */
class NotificationBroadcastResource extends JsonResource
{
    /** @return array<string, mixed> */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id, 'title' => $this->title, 'body' => $this->body, 'template_id' => $this->template_id,
            'audience' => $this->audience, 'channels' => $this->channels, 'status' => $this->status,
            'scheduled_at' => $this->scheduled_at?->toIso8601String(), 'started_at' => $this->started_at?->toIso8601String(),
            'finished_at' => $this->finished_at?->toIso8601String(), 'recipients_count' => $this->recipients_count,
            'error' => $this->error, 'created_by' => $this->created_by, 'created_at' => $this->created_at?->toIso8601String(),
        ];
    }
}
