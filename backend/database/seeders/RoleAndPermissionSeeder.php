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
            'login_history.view',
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
            'notifications.view',
            'notifications.send',
            'notification_templates.manage',
            'alerts.receive',
            'reviews.view',
            'reviews.moderate',
            'maintenance.view_all',
            'maintenance.manage',
            'maintenance.assign',
            'tickets.view',
            'tickets.manage',
            'complaints.view',
            'complaints.manage',
            'disputes.view',
            'disputes.manage',
            'support.assign',
            // Phase 7.4–7.6
            'analytics.users',
            'analytics.properties',
            'analytics.occupancy',
            'analytics.bookings',
            'analytics.financial',
            'analytics.maintenance',
            'exports.create',
            'exports.download_all',
            'staff.manage',
            'files.view',
            'files.delete',
            // Phase 8.1 CMS
            'cms_pages.manage',
            'faqs.manage',
            'banners.manage',
            'contact_messages.manage',
            // Phase 8 marketing
            'campaigns.manage',
            'coupons.manage',
            'referrals.view',
            'marketing_analytics.view',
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
                'occupancy.view', 'contracts.view', 'payments.view', 'maintenance.view_all', 'maintenance.manage', 'maintenance.assign',
                'tickets.view', 'tickets.manage', 'complaints.view', 'complaints.manage', 'disputes.view', 'disputes.manage', 'support.assign', 'alerts.receive', 'contact_messages.manage',
            ],
            'moderator' => ['dashboard.view', 'users.view', 'properties.view_all', 'properties.approve', 'properties.verify', 'users.verify', 'listings.view_all', 'listings.moderate', 'reviews.view', 'reviews.moderate', 'alerts.receive'],
            'finance' => [
                'dashboard.view', 'dashboard.financial', 'bookings.view_all', 'requests.view_all', 'rentals.view_all',
                'payments.view', 'payments.record', 'payments.record_platform', 'commissions.view',
                'commissions.manage', 'refunds.view', 'refunds.manage', 'settings.commission.manage',
                'analytics.financial', 'exports.create',
            ],
            'content_manager' => ['universities.manage', 'nearby_places.manage', 'notification_templates.manage', 'cms_pages.manage', 'faqs.manage', 'banners.manage', 'campaigns.manage', 'marketing_analytics.view'],
        ];
        foreach ($staffPermissions as $roleName => $rolePermissions) {
            $role = Role::firstOrCreate(['name' => $roleName, 'guard_name' => 'web']);
            $role->syncPermissions($rolePermissions);
        }

        // Platform owner gets all permissions
        $platformOwnerRole->syncPermissions(Permission::all());
    }
}
