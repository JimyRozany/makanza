<?php

namespace Database\Seeders;

use App\Enums\LandlordVerificationStatus;
use App\Enums\UserStatus;
use App\Models\LandlordProfile;
use App\Models\User;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Hash;

class DevUserSeeder extends Seeder
{
    /**
     * Run the database seeds.
     */
    public function run(): void
    {
        // 1. Platform Owner (Admin)
        $admin = User::firstOrCreate(
            ['email' => 'admin@makanza.local'],
            [
                'name' => 'Platform Admin',
                'password' => Hash::make('Password123!'),
                'locale' => 'en',
                'status' => UserStatus::Active,
                'email_verified_at' => now(),
            ]
        );
        $admin->syncRoles(['platform_owner']);

        // 2. Landlord
        $landlord = User::firstOrCreate(
            ['email' => 'landlord@makanza.local'],
            [
                'name' => 'Demo Landlord',
                'phone' => '+201000000001',
                'password' => Hash::make('Password123!'),
                'locale' => 'en',
                'status' => UserStatus::Active,
                'email_verified_at' => now(),
            ]
        );
        $landlord->syncRoles(['landlord']);
        LandlordProfile::firstOrCreate(
            ['user_id' => $landlord->id],
            [
                'display_name' => 'Demo Landlord Properties',
                'bio' => 'Professional property manager and owner.',
                'contact_phone' => '+201000000001',
                'contact_email' => 'landlord@makanza.local',
                'verification_status' => LandlordVerificationStatus::Unverified,
            ]
        );

        // 3. Tenant
        $tenant = User::firstOrCreate(
            ['email' => 'tenant@makanza.local'],
            [
                'name' => 'Demo Tenant',
                'phone' => '+201000000002',
                'password' => Hash::make('Password123!'),
                'locale' => 'en',
                'status' => UserStatus::Active,
                'email_verified_at' => now(),
            ]
        );
        $tenant->syncRoles(['tenant']);
    }
}
