<?php

namespace App\Services;

use App\Enums\UserStatus;
use App\Exceptions\ApiException;
use App\Models\User;
use App\Notifications\UserInvitedNotification;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Password;
use Illuminate\Support\Str;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;

/**
 * Staff accounts (7.5, D50): staff are users holding a role other than `tenant`/`landlord`.
 * Anti-escalation: nobody grants a permission they do not hold, nobody changes their own roles or status,
 * nobody manages a staff member who holds permissions they lack (so `platform_owner` stays immutable for
 * everyone else), and the last active `platform_owner` cannot be suspended or demoted.
 */
class StaffService
{
    public const PORTAL_ROLES = ['tenant', 'landlord'];

    public function __construct(
        private AuditLogger $audit,
        private StatusHistoryRecorder $history,
        private UserStatusService $statuses,
    ) {}

    /** @return Builder<User> */
    public static function query(): Builder
    {
        return User::query()
            ->whereHas('roles', fn ($q) => $q->whereNotIn('name', self::PORTAL_ROLES))
            ->whereDoesntHave('roles', fn ($q) => $q->whereIn('name', self::PORTAL_ROLES));
    }

    public static function isStaff(User $user): bool
    {
        $roles = $user->getRoleNames();

        return $roles->isNotEmpty() && $roles->intersect(self::PORTAL_ROLES)->isEmpty();
    }

    /**
     * Invites a staff member: `pending` account + set-password email (same flow as 7.2-B invites).
     *
     * @param  array{name: string, email: string, phone?: string|null, locale?: string|null, roles: list<string>}  $data
     */
    public function invite(array $data, User $actor): User
    {
        $this->assertGrantable($data['roles'], $actor);
        $user = DB::transaction(function () use ($data, $actor): User {
            $user = User::withoutEvents(fn () => User::query()->forceCreate([
                'name' => $data['name'],
                'email' => $data['email'],
                'password' => Hash::make(Str::random(64)),
                'phone' => $data['phone'] ?? null,
                'locale' => $data['locale'] ?? 'en',
                'status' => UserStatus::Pending,
            ]));
            $user->syncRoles($data['roles']);
            $this->history->record($user, null, UserStatus::Pending->value, $actor->id, 'invited');
            // `user.invited` lets the reset-password flow activate the account (UserAccountService::acceptInvitation).
            $this->audit->record('user.invited', $user, null, ['roles' => $data['roles'], 'status' => UserStatus::Pending->value, 'staff' => true], $actor);

            return $user;
        });
        $user->notify(new UserInvitedNotification(Password::broker()->createToken($user)));

        return $user;
    }

    /** @param  array{name?: string, phone?: string|null, locale?: string}  $data */
    public function update(User $staff, array $data, User $actor): User
    {
        $this->assertManageable($staff, $actor, allowSelf: true);
        $old = array_intersect_key($staff->only(['name', 'phone', 'locale']), $data);
        $staff->forceFill($data)->save();
        if ($data !== []) {
            $this->audit->record('staff.updated', $staff, $old, $data, $actor);
        }

        return $staff->refresh();
    }

    public function suspend(User $staff, User $actor, string $reason): User
    {
        $this->assertManageable($staff, $actor);
        $this->assertNotLastOwner($staff);

        return $this->statuses->suspend($staff, $actor, $reason);
    }

    public function activate(User $staff, User $actor): User
    {
        $this->assertManageable($staff, $actor);

        return $this->statuses->activate($staff, $actor);
    }

    /** @param  list<string>  $roles */
    public function syncRoles(User $staff, array $roles, User $actor): User
    {
        $this->assertManageable($staff, $actor);
        $this->assertGrantable($roles, $actor);
        if ($staff->hasRole('platform_owner') && ! in_array('platform_owner', $roles, true)) {
            $this->assertNotLastOwner($staff);
        }

        return DB::transaction(function () use ($staff, $roles, $actor): User {
            $old = $staff->getRoleNames()->sort()->values()->all();
            $staff->syncRoles($roles);
            app(PermissionRegistrar::class)->forgetCachedPermissions();
            $this->audit->record('staff.roles_changed', $staff, ['roles' => $old], ['roles' => collect($roles)->sort()->values()->all()], $actor);

            return $staff->refresh();
        });
    }

    /** Roles must be existing staff roles whose permissions the caller already holds. */
    public function assertGrantable(array $roles, User $actor): void
    {
        $found = Role::query()->where('guard_name', 'web')->whereIn('name', $roles)->with('permissions:id,name')->get();
        if ($found->count() !== count(array_unique($roles)) || $found->pluck('name')->intersect(self::PORTAL_ROLES)->isNotEmpty()) {
            throw new ApiException('invalid_role', 'Choose existing staff roles only.', 422, ['roles' => ['Choose existing staff roles only.']]);
        }
        $missing = $found->flatMap(fn (Role $role) => $role->permissions->pluck('name'))->unique()
            ->reject(fn (string $permission): bool => $actor->can($permission))->values();
        if ($missing->isNotEmpty()) {
            throw new ApiException('role_escalation', 'You cannot grant permissions you do not hold.', 422, ['permissions' => $missing->all()]);
        }
    }

    private function assertManageable(User $staff, User $actor, bool $allowSelf = false): void
    {
        if (! $allowSelf && $staff->is($actor)) {
            throw new ApiException('forbidden', 'You cannot change your own access.', 403);
        }
        $missing = $staff->getAllPermissions()->pluck('name')->reject(fn (string $permission): bool => $actor->can($permission));
        if (! $staff->is($actor) && $missing->isNotEmpty()) {
            throw new ApiException('role_escalation', 'This staff member holds permissions you do not have.', 422, ['permissions' => $missing->values()->all()]);
        }
    }

    private function assertNotLastOwner(User $staff): void
    {
        if (! $staff->hasRole('platform_owner')) {
            return;
        }
        $others = User::role('platform_owner')->whereKeyNot($staff->id)->where('status', UserStatus::Active->value)->count();
        if ($others === 0) {
            throw new ApiException('last_platform_owner', 'The last active platform owner cannot be suspended or demoted.', 422);
        }
    }
}
