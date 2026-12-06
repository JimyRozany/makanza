<?php

namespace App\Jobs;

use App\Services\NotificationBroadcastService;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;

class SendNotificationBroadcast implements ShouldQueue
{
    use Queueable;

    public int $tries = 1;

    public function __construct(public int $broadcastId) {}

    public function handle(NotificationBroadcastService $service): void
    {
        $service->send($this->broadcastId);
    }
}
