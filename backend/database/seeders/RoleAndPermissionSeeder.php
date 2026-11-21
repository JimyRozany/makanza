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
            'universities.manage',
            'nearby_places.manage',
            'property_types.manage',
            'amenities.manage',
            'settings.manage',
            'settings.commission.manage',
            'settings.security.manage',
            'audit_logs.view',
            'roles.manage',
            'properties.manage',
            'properties.approve',
            'properties.feature',
            'properties.verify',
            'units.manage',
            'occupancy.view',
            'users.create',
            'users.update',
            'users.delete',
            'users.block',
            'users.verify',
            'users.view_activity',
            'users.view_sensitive',
            'dashboard.financial',
            'bookings.view_all',
            'bookings.manage',
            'rentals.view_all',
            'rentals.manage',
            'contracts.view',
            'contracts.review',
            'payments.view',
            'payments.record',
            'payments.record_platform',
            'commissions.view',
            'commissions.manage',
            'refunds.view',
            'refunds.manage',
        ];

        foreach ($permissions as $permission) {
            Permission::firstOrCreate(['name' => $permission, 'guard_name' => 'web']);
        }

        // Create roles
        $platformOwnerRole = Role::firstOrCreate(['name' => 'platform_owner', 'guard_name' => 'web']);
        Role::firstOrCreate(['name' => 'landlord', 'guard_name' => 'web']);
        Role::firstOrCreate(['name' => 'tenant', 'guard_name' => 'web']);

        $staffPermissions = [
            'support_agent' => [
                'dashboard.view', 'users.view', 'bookings.view_all', 'requests.view_all', 'rentals.view_all',
                'occupancy.view', 'contracts.view', 'payments.view',
            ],
            'moderator' => ['dashboard.view', 'users.view', 'properties.view_all', 'properties.approve', 'properties.verify', 'users.verify', 'listings.view_all', 'listings.moderate'],
            'finance' => [
                'dashboard.view', 'dashboard.financial', 'bookings.view_all', 'requests.view_all', 'rentals.view_all',
                'payments.view', 'payments.record', 'payments.record_platform', 'commissions.view',
                'commissions.manage', 'refunds.view', 'refunds.manage', 'settings.commission.manage',
            ],
            'content_manager' => ['universities.manage', 'nearby_places.manage'],
        ];
        foreach ($staffPermissions as $roleName => $rolePermissions) {
            $role = Role::firstOrCreate(['name' => $roleName, 'guard_name' => 'web']);
            $role->syncPermissions($rolePermissions);
        }

        // Platform owner gets all permissions
        $platformOwnerRole->syncPermissions(Permission::all());
    }
}
