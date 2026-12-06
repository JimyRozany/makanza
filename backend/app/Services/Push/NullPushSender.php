<?php

namespace App\Services\Push;

use App\Contracts\PushSender;
use App\Models\DeviceToken;

class NullPushSender implements PushSender
{
    public function send(DeviceToken $device, string $title, string $body, array $data = []): bool
    {
        return false;
    }
}
