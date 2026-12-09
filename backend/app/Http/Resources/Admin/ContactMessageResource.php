<?php

namespace App\Http\Resources\Admin;

use App\Models\ContactMessage;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @mixin ContactMessage
 */
class ContactMessageResource extends JsonResource
{
    /** @return array<string, mixed> */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id, 'name' => $this->name, 'email' => $this->email, 'phone' => $this->phone, 'subject' => $this->subject,
            'message' => $this->message, 'status' => $this->status, 'user_id' => $this->user_id,
            'handled_by' => $this->handler ? ['id' => $this->handler->id, 'name' => $this->handler->name] : null,
            'handled_at' => $this->handled_at?->toIso8601String(), 'created_at' => $this->created_at?->toIso8601String(),
        ];
    }
}
