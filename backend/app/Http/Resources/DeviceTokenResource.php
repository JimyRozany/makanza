<?php

namespace App\Http\Resources;

use App\Models\DeviceToken;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** @mixin DeviceToken  The token itself is never returned. */
class DeviceTokenResource extends JsonResource
{
    /** @return array<string, mixed> */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id, 'platform' => $this->platform, 'device_name' => $this->device_name,
            'app_version' => $this->app_version, 'locale' => $this->locale,
            'last_used_at' => $this->last_used_at?->toIso8601String(), 'created_at' => $this->created_at?->toIso8601String(),
        ];
    }
}
