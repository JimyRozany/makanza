<?php

namespace App\Contracts;

use App\Models\DeviceToken;

/** Push provider boundary (Q28 undecided). Implementations must never log the device token. */
interface PushSender
{
    /**
     * @param  array<string, mixed>  $data
     * @return bool true when the provider accepted the message
     */
    public function send(DeviceToken $device, string $title, string $body, array $data = []): bool;
}
