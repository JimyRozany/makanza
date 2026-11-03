<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;

class RoleAndPermissionSeeder extends Seeder
{
    /**
     * Run the database seeds.
     */
    public function run(): void
    {
        // Reset cached roles and permissions
        app()[PermissionRegistrar::class]->forgetCachedPermissions();

        $permissions = [
            'dashboard.view',
            'users.view',
            'users.manage',
            'listings.view_all',
            'listings.moderate',
            'properties.view_all',
            'requests.view_all',
            'reports.view',
            'reports.handle',
            'locations.manage',
            'property_types.manage',
            'amenities.manage',
            'settings.manage',
            'audit_logs.view',
            'roles.manage',
        ];

        foreach ($permissions as $permission) {
            Permission::firstOrCreate(['name' => $permission, 'guard_name' => 'web']);
        }

        // Create roles
        $platformOwnerRole = Role::firstOrCreate(['name' => 'platform_owner', 'guard_name' => 'web']);
        Role::firstOrCreate(['name' => 'landlord', 'guard_name' => 'web']);
        Role::firstOrCreate(['name' => 'tenant', 'guard_name' => 'web']);

        // Platform owner gets all permissions
        $platformOwnerRole->syncPermissions(Permission::all());
    }
}
