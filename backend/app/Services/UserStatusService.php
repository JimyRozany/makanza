<?php

namespace App\Services;

use App\Enums\UserStatus;
use App\Exceptions\ApiException;
use App\Models\User;
use Illuminate\Support\Facades\DB;

/**
 * Admin account status changes (7.2, D36): suspend/activate (`users.manage`), block/unblock (`users.block`).
 * Every change writes a status history row (with the reason) and an audit log entry. Suspending or
 * blocking revokes every API token; cookie sessions are ended by the `active` middleware on the next request.
 */
class UserStatusService
{
    public function __construct(
        private StatusHistoryRecorder $historyRecorder,
        private AuditLogger $auditLogger,
        private LoginHistoryRecorder $loginHistory,
    ) {}

    public function suspend(User $user, User $actor, string $reason): User
    {
        return $this->transition($user, $actor, UserStatus::Suspended, $reason, [UserStatus::Active, UserStatus::Pending], 'user.suspended');
    }

    public function activate(User $user, User $actor): User
    {
        return $this->transition($user, $actor, UserStatus::Active, null, [UserStatus::Suspended, UserStatus::Deactivated, UserStatus::Pending], 'user.activated');
    }

    public function block(User $user, User $actor, string $reason): User
    {
        return $this->transition($user, $actor, UserStatus::Blocked, $reason,
            [UserStatus::Active, UserStatus::Pending, UserStatus::Suspended, UserStatus::Deactivated], 'user.blocked');
    }

    /** D36: a blocked account becomes suspended, so it still needs an explicit activation. */
    public function unblock(User $user, User $actor): User
    {
        return $this->transition($user, $actor, UserStatus::Suspended, null, [UserStatus::Blocked], 'user.unblocked');
    }

    /** @param list<UserStatus> $allowedFrom */
    private function transition(User $user, User $actor, UserStatus $to, ?string $reason, array $allowedFrom, string $action): User
    {
        return DB::transaction(function () use ($user, $actor, $to, $reason, $allowedFrom, $action): User {
            $locked = User::query()->lockForUpdate()->findOrFail($user->id);
            $from = $locked->status;
            if (! in_array($from, $allowedFrom, true)) {
                throw new ApiException('invalid_transition', 'This account status change is not allowed.', 422);
            }

            // Saved without model events so the status history row carries the reason (HasStatusHistory would record it without one).
            User::withoutEvents(fn () => $locked->forceFill(['status' => $to])->save());
            $this->historyRecorder->record($locked, $from->value, $to->value, $actor->id, $reason);
            $this->auditLogger->record($action, $locked, ['status' => $from->value], array_filter(['status' => $to->value, 'reason' => $reason]), $actor);

            if (in_array($to, [UserStatus::Suspended, UserStatus::Blocked], true)) {
                if ($locked->tokens()->delete() > 0) {
                    $this->loginHistory->record('token_revoked', $locked, 'sanctum');
                }
            }

            return $locked->refresh();
        });
    }
}
