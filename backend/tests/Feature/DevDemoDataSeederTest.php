<?php

use App\Models\Booking;
use App\Models\Conversation;
use App\Models\RentalListing;
use App\Models\User;
use Database\Seeders\DevDemoDataSeeder;
use Database\Seeders\DevLocationSeeder;
use Database\Seeders\DevUserSeeder;
use Database\Seeders\ReferenceDataSeeder;
use Database\Seeders\RoleAndPermissionSeeder;

test('demo data seeder builds usable data for every dashboard and is idempotent', function () {
    $this->seed([RoleAndPermissionSeeder::class, ReferenceDataSeeder::class, DevUserSeeder::class, DevLocationSeeder::class, DevDemoDataSeeder::class]);

    expect(User::query()->where('email', 'landlord2@makanza.local')->exists())->toBeTrue()
        ->and(RentalListing::query()->where('status', 'published')->count())->toBeGreaterThanOrEqual(5)
        ->and(Booking::query()->count())->toBeGreaterThanOrEqual(6)
        ->and(Conversation::query()->count())->toBe(3);

    $tenant = User::query()->where('email', 'tenant@makanza.local')->firstOrFail();
    expect($tenant->notifications()->count())->toBeGreaterThan(0);

    $counts = [User::count(), RentalListing::count(), Booking::count()];
    $this->seed(DevDemoDataSeeder::class);
    expect([User::count(), RentalListing::count(), Booking::count()])->toBe($counts);
});
