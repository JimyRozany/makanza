<?php

namespace App\Services\Push;

use App\Contracts\PushSender;
use App\Models\DeviceToken;
use Illuminate\Support\Facades\Log;

class LogPushSender implements PushSender
{
    public function send(DeviceToken $device, string $title, string $body, array $data = []): bool
    {
        Log::info('push.log', ['device_id' => $device->id, 'user_id' => $device->user_id, 'platform' => $device->platform, 'title' => $title]);

        return true;
    }
}
