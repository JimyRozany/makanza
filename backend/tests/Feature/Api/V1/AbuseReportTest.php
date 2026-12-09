<?php

use App\Models\AbuseReport;
use App\Models\Property;
use Database\Seeders\RoleAndPermissionSeeder;
use Laravel\Sanctum\Sanctum;

beforeEach(function () {
    $this->seed(RoleAndPermissionSeeder::class);
    $this->reporter = userWithRole('tenant');
});

test('authenticated users can report targets once and cannot reopen an active duplicate', function () {
    $property = Property::factory()->create();

    Sanctum::actingAs($this->reporter);
    $this->postJson('/api/v1/reports', [
        'reportable_type' => 'property',
        'reportable_id' => $property->id,
        'reason' => 'fraud',
        'details' => 'Misleading listing details',
    ])->assertCreated()->assertJsonPath('data.status', 'open');

    $this->postJson('/api/v1/reports', [
        'reportable_type' => 'property',
        'reportable_id' => $property->id,
        'reason' => 'spam',
    ])->assertStatus(409)->assertJsonPath('code', 'duplicate_open_report');

    expect(AbuseReport::count())->toBe(1);
});

test('report validation rejects unknown targets and reasons', function () {
    $this->postJson('/api/v1/reports', [
        'reportable_type' => 'property',
        'reportable_id' => 999999,
        'reason' => 'spam',
    ])->assertUnauthorized();

    Sanctum::actingAs($this->reporter);
    $this->postJson('/api/v1/reports', [
        'reportable_type' => 'property',
        'reportable_id' => 999999,
        'reason' => 'spam',
    ])->assertUnprocessable();

    $this->postJson('/api/v1/reports', [
        'reportable_type' => 'property',
        'reportable_id' => Property::factory()->create()->id,
        'reason' => 'unknown',
    ])->assertUnprocessable();
});

test('admin report queue is permission gated and supports resolve or dismiss', function () {
    $property = Property::factory()->create();
    Sanctum::actingAs($this->reporter);
    $id = $this->postJson('/api/v1/reports', [
        'reportable_type' => 'property',
        'reportable_id' => $property->id,
        'reason' => 'inappropriate',
    ])->assertCreated()->json('data.id');

    foreach ([userWithRole('tenant'), staffWithPermissions(['dashboard.view'])] as $user) {
        Sanctum::actingAs($user);
        $this->getJson('/api/v1/admin/reports')->assertForbidden();
        $this->postJson("/api/v1/admin/reports/{$id}/resolve", ['note' => 'Handled'])->assertForbidden();
    }

    $admin = staffWithPermissions(['reports.view', 'reports.handle']);
    Sanctum::actingAs($admin);
    $this->getJson('/api/v1/admin/reports')->assertOk()->assertJsonCount(1, 'data');
    $this->getJson("/api/v1/admin/reports/{$id}")
        ->assertOk()->assertJsonPath('data.status', 'reviewing');
    $this->postJson("/api/v1/admin/reports/{$id}/resolve", ['note' => 'Reviewed and resolved'])
        ->assertOk()->assertJsonPath('data.status', 'resolved');

    $this->postJson("/api/v1/admin/reports/{$id}/dismiss", ['note' => 'Duplicate'])
        ->assertStatus(422);
});

test('closed reports reject resolve and dismiss with the invalid_transition code', function () {
    $closed = fn (string $status) => tap(AbuseReport::create([
        'reporter_id' => $this->reporter->id,
        'reportable_type' => 'property',
        'reportable_id' => Property::factory()->create()->id,
        'reason' => 'spam',
    ]), fn (AbuseReport $report) => $report->forceFill(['status' => $status])->save());
    $resolved = $closed('resolved');
    $dismissed = $closed('dismissed');
    Sanctum::actingAs(staffWithPermissions(['reports.view', 'reports.handle']));

    foreach ([$resolved, $dismissed] as $report) {
        $this->postJson("/api/v1/admin/reports/{$report->id}/resolve", ['note' => 'Again'])
            ->assertUnprocessable()->assertJsonPath('code', 'invalid_transition');
        $this->postJson("/api/v1/admin/reports/{$report->id}/dismiss")
            ->assertUnprocessable()->assertJsonPath('code', 'invalid_transition');
        expect($report->fresh()->status)->toBe($report->status);
    }
});
