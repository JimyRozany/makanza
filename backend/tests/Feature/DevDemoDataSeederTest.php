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

    // Stage R R3: a sale apartment, a family rent, a student per-bed rent, and a shop for rent and for sale.
    $published = RentalListing::query()->where('status', 'published')->with('unit.property.propertyType')->get();
    $has = fn (callable $match): bool => $published->contains($match);
    expect($has(fn ($l) => $l->purpose->value === 'sale' && $l->unit->property->propertyType->key === 'apartment'))->toBeTrue()
        ->and($has(fn ($l) => $l->purpose->value === 'rent' && $l->audience?->value === 'family'))->toBeTrue()
        ->and($has(fn ($l) => $l->audience?->value === 'student' && $l->unit->rental_mode->value === 'per_bed'))->toBeTrue()
        ->and($has(fn ($l) => $l->audience?->value === 'commercial' && $l->unit->property->propertyType->key === 'shop'))->toBeTrue()
        ->and($has(fn ($l) => $l->purpose->value === 'sale' && $l->unit->property->propertyType->key === 'shop'))->toBeTrue();

    $tenant = User::query()->where('email', 'tenant@makanza.local')->firstOrFail();
    expect($tenant->notifications()->count())->toBeGreaterThan(0);

    $counts = [User::count(), RentalListing::count(), Booking::count()];
    $this->seed(DevDemoDataSeeder::class);
    expect([User::count(), RentalListing::count(), Booking::count()])->toBe($counts);
});
