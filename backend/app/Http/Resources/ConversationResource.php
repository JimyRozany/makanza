<?php

namespace App\Http\Resources;

use App\Models\Conversation;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * Expects `listing`, `participants.user` loaded; optional `latest_message` and `unread_count` attributes
 * are set by ConversationController. Never exposes the counterpart's email/phone.
 *
 * @mixin Conversation
 */
class ConversationResource extends JsonResource
{
    /** @return array<string, mixed> */
    public function toArray(Request $request): array
    {
        $me = $request->user()?->id;
        $other = $this->participants->firstWhere(fn ($p) => $p->user_id !== $me)?->user;
        $latest = $this->resource->relationLoaded('latestMessage') ? $this->resource->latestMessage : null;

        return [
            'id' => $this->id,
            'listing' => $this->listing ? ['id' => $this->listing->id, 'title' => $this->listing->title, 'slug' => $this->listing->slug] : null,
            'counterpart' => $other ? ['id' => $other->id, 'name' => $other->name] : null,
            'last_message' => $latest ? new MessageResource($latest) : null,
            'last_message_at' => $this->last_message_at?->toIso8601String(),
            'unread_count' => (int) ($this->unread_count ?? 0),
            'created_at' => $this->created_at?->toIso8601String(),
        ];
    }
}
