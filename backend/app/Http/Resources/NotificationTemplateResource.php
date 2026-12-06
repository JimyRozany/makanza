<?php

namespace App\Http\Resources;

use App\Models\NotificationTemplate;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** @mixin NotificationTemplate */
class NotificationTemplateResource extends JsonResource
{
    /** @return array<string, mixed> */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id, 'key' => $this->key, 'channel' => $this->channel, 'locale' => $this->locale,
            'subject' => $this->subject, 'body' => $this->body, 'is_system' => $this->is_system, 'is_active' => $this->is_active,
            'allowed_placeholders' => \App\Support\NotificationPlaceholders::allowed($this->key),
            'updated_at' => $this->updated_at?->toIso8601String(),
        ];
    }
}
