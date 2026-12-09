<?php

use App\Enums\RentPaymentStatus;
use App\Models\Rental;
use App\Models\RentPayment;
use Database\Seeders\RoleAndPermissionSeeder;
use Laravel\Sanctum\Sanctum;

beforeEach(function () {
    $this->seed(RoleAndPermissionSeeder::class);
});

test('tenant dashboard counts only the tenant payments and returns the earliest due one as next', function () {
    $student = userWithRole('tenant');
    $rental = Rental::factory()->create(['student_id' => $student->id]);
    $overdue = RentPayment::factory()->create([
        'rental_id' => $rental->id, 'status' => RentPaymentStatus::Overdue,
        'period_start' => now()->subMonthNoOverflow()->startOfMonth()->toDateString(),
        'period_end' => now()->startOfMonth()->subDay()->toDateString(),
        'due_date' => now()->subMonthNoOverflow()->startOfMonth()->toDateString(), 'amount' => '4500.000',
    ]);
    RentPayment::factory()->create(['rental_id' => $rental->id, 'status' => RentPaymentStatus::Due]);
    RentPayment::factory()->create(['status' => RentPaymentStatus::Overdue]);

    Sanctum::actingAs($student);
    $this->getJson('/api/v1/tenant/dashboard')
        ->assertOk()
        ->assertJsonPath('data.payments.due', 1)
        ->assertJsonPath('data.payments.overdue', 1)
        ->assertJsonPath('data.payments.next.id', $overdue->id)
        ->assertJsonPath('data.payments.next.status', 'overdue')
        ->assertJsonPath('data.payments.next.due_date', $overdue->due_date->toDateString())
        ->assertJsonPath('data.payments.next.amount.currency', $rental->currency_code);
});

test('tenant dashboard returns no next payment when nothing is due', function () {
    Sanctum::actingAs(userWithRole('tenant'));

    $this->getJson('/api/v1/tenant/dashboard')
        ->assertOk()
        ->assertJsonPath('data.payments.next', null)
        ->assertJsonPath('data.payments.due', 0);
});
