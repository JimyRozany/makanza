<?php

namespace App\Http\Resources;

use App\Models\NotificationDelivery;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** @mixin NotificationDelivery */
class NotificationDeliveryResource extends JsonResource
{
    /** @return array<string, mixed> */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id, 'user_id' => $this->user_id, 'channel' => $this->channel, 'status' => $this->status,
            'error' => $this->error, 'notification_id' => $this->notification_id, 'sent_at' => $this->sent_at?->toIso8601String(),
        ];
    }
}
