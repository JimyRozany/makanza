<?php

namespace App\Services;

use App\Models\LoginHistory;
use App\Models\User;

/**
 * Writes `login_history` rows (7.2-D, D39). An attempt for an unknown email stores only a SHA-256 hash of
 * the lower-cased email, never the address itself.
 */
class LoginHistoryRecorder
{
    public function record(string $event, ?User $user, string $guard, ?string $attemptedEmail = null): LoginHistory
    {
        $request = request();
        $requestId = $request->attributes->get('request_id');

        return LoginHistory::query()->create([
            'user_id' => $user?->id,
            'identifier_hash' => $user === null && $attemptedEmail !== null ? hash('sha256', mb_strtolower(trim($attemptedEmail))) : null,
            'event' => $event,
            'guard' => $guard,
            'ip_address' => $request->ip(),
            'user_agent' => substr((string) $request->userAgent(), 0, 255) ?: null,
            'request_id' => is_string($requestId) ? substr($requestId, 0, 36) : null,
            'created_at' => now(),
        ]);
    }
}
