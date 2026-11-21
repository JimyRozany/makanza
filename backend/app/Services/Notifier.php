<?php

namespace App\Services;

use App\Models\User;
use App\Notifications\PlatformNotification;
use Illuminate\Support\Facades\DB;

class Notifier
{
    /** @param array<string, mixed> $data */
    public function send(?User $user, string $type, string $title, string $body, array $data = []): void
    {
        if ($user === null) {
            return;
        }

        DB::afterCommit(fn () => $user->notify(new PlatformNotification($type, $title, $body, $data)));
    }
}
