<?php

namespace App\Services;

use App\Exceptions\ApiException;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;

/**
 * Staff roles (7.5, D50): `platform_owner`, `tenant` and `landlord` are read-only; a role may only hold
 * permissions the caller holds, and a role the caller could not have created cannot be edited or deleted.
 */
class RoleService
{
    public const SYSTEM_ROLES = ['platform_owner', 'tenant', 'landlord'];

    public function __construct(private AuditLogger $audit) {}

    /** @param  list<string>  $permissions */
    public function create(string $name, array $permissions, User $actor): Role
    {
        $this->assertPermissions($permissions, $actor);

        return DB::transaction(function () use ($name, $permissions, $actor): Role {
            $role = Role::query()->create(['name' => $name, 'guard_name' => 'web']);
            $role->syncPermissions($permissions);
            $this->forget();
            $this->audit->record('role.created', $role, null, ['name' => $name, 'permissions' => $this->sorted($permissions)], $actor);

            return $role->load('permissions');
        });
    }

    /** @param  list<string>  $permissions */
    public function update(Role $role, ?string $name, array $permissions, User $actor): Role
    {
        $this->assertEditable($role, $actor);
        $this->assertPermissions($permissions, $actor);

        return DB::transaction(function () use ($role, $name, $permissions, $actor): Role {
            $old = ['name' => $role->name, 'permissions' => $this->sorted($role->permissions->pluck('name')->all())];
            if ($name !== null) {
                $role->forceFill(['name' => $name])->save();
            }
            $role->syncPermissions($permissions);
            $this->forget();
            $this->audit->record('role.updated', $role, $old, ['name' => $role->name, 'permissions' => $this->sorted($permissions)], $actor);

            return $role->load('permissions');
        });
    }

    public function delete(Role $role, User $actor): void
    {
        $this->assertEditable($role, $actor);
        if (DB::table(config('permission.table_names.model_has_roles'))->where('role_id', $role->id)->exists()) {
            throw new ApiException('role_in_use', 'Move the staff members to another role before deleting this one.', 409);
        }
        DB::transaction(function () use ($role, $actor): void {
            $this->audit->record('role.deleted', $role, ['name' => $role->name, 'permissions' => $this->sorted($role->permissions->pluck('name')->all())], null, $actor);
            $role->delete();
            $this->forget();
        });
    }

    private function assertEditable(Role $role, User $actor): void
    {
        if (in_array($role->name, self::SYSTEM_ROLES, true)) {
            throw new ApiException('role_read_only', 'System roles cannot be changed.', 422);
        }
        $missing = $role->permissions->pluck('name')->reject(fn (string $p): bool => $actor->can($p))->values();
        if ($missing->isNotEmpty()) {
            throw new ApiException('role_escalation', 'This role holds permissions you do not have.', 422, ['permissions' => $missing->all()]);
        }
    }

    /** @param  list<string>  $permissions */
    private function assertPermissions(array $permissions, User $actor): void
    {
        $known = Permission::query()->where('guard_name', 'web')->whereIn('name', $permissions)->pluck('name');
        if ($known->count() !== count(array_unique($permissions))) {
            throw new ApiException('validation_failed', 'Unknown permission.', 422, ['permissions' => array_values(array_diff($permissions, $known->all()))]);
        }
        $missing = collect($permissions)->reject(fn (string $p): bool => $actor->can($p))->values();
        if ($missing->isNotEmpty()) {
            throw new ApiException('role_escalation', 'You cannot grant permissions you do not hold.', 422, ['permissions' => $missing->all()]);
        }
    }

    /** @return list<string> */
    private function sorted(array $permissions): array
    {
        sort($permissions);

        return array_values($permissions);
    }

    private function forget(): void
    {
        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }
}
