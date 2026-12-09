<?php

use App\Models\ReportExport;
use App\Models\User;
use Database\Seeders\RoleAndPermissionSeeder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Laravel\Sanctum\Sanctum;
use Spatie\Permission\Models\Role;

beforeEach(function () {
    $this->seed(RoleAndPermissionSeeder::class);
    Storage::fake('private');
});

test('a CSV export is queued, generated and downloaded with neutralised cells', function () {
    $student = userWithRole('tenant');
    $student->forceFill(['name' => '=HYPERLINK("http://evil.test")'])->save();
    $staff = staffWithPermissions(['analytics.users', 'exports.create']);
    Sanctum::actingAs($staff);

    $id = $this->postJson('/api/v1/admin/exports', ['report' => 'users', 'format' => 'csv', 'filters' => ['role' => 'tenant']])
        ->assertStatus(202)->assertJsonPath('data.report', 'users')->json('data.id');

    $export = ReportExport::query()->findOrFail($id);
    expect($export->status)->toBe('ready')
        ->and($export->row_count)->toBe(1)
        ->and($export->expires_at->isFuture())->toBeTrue();
    $this->getJson("/api/v1/admin/exports/{$id}")->assertOk()->assertJsonPath('data.status', 'ready')->assertJsonMissingPath('data.path');

    $csv = $this->get("/api/v1/admin/exports/{$id}/download")->assertOk()->streamedContent();
    expect($csv)->toContain("\"'=HYPERLINK(\"\"http://evil.test\"\")\"")
        ->and($csv)->toContain($student->email);
    $this->assertDatabaseHas('audit_logs', ['action' => 'report_export.downloaded', 'auditable_id' => $id]);
});

test('XLSX and PDF exports are generated', function (string $format, string $magic) {
    userWithRole('landlord');
    Sanctum::actingAs(staffWithPermissions(['analytics.users', 'exports.create']));

    $id = $this->postJson('/api/v1/admin/exports', ['report' => 'users', 'format' => $format])->assertStatus(202)->json('data.id');

    $export = ReportExport::query()->findOrFail($id);
    expect($export->status)->toBe('ready')
        ->and(str_starts_with(Storage::disk('private')->get($export->path), $magic))->toBeTrue();
})->with([['xlsx', 'PK'], ['pdf', '%PDF']]);

test('exports need the report permission and validated filters', function () {
    Sanctum::actingAs(staffWithPermissions(['analytics.financial', 'exports.create']));

    $this->postJson('/api/v1/admin/exports', ['report' => 'users', 'format' => 'csv'])->assertForbidden();
    $this->postJson('/api/v1/admin/exports', ['report' => 'financial', 'format' => 'doc'])->assertUnprocessable();
    $this->postJson('/api/v1/admin/exports', ['report' => 'financial', 'format' => 'csv', 'filters' => ['role' => 'tenant']])->assertUnprocessable();
    expect(ReportExport::query()->count())->toBe(0);
});

test('another staff member gets 404 unless they hold exports.download_all', function () {
    $owner = staffWithPermissions(['analytics.users', 'exports.create']);
    Sanctum::actingAs($owner);
    $id = $this->postJson('/api/v1/admin/exports', ['report' => 'users', 'format' => 'csv'])->json('data.id');

    Sanctum::actingAs(staffWithPermissions(['analytics.properties', 'exports.create']));
    $this->getJson('/api/v1/admin/exports')->assertOk()->assertJsonCount(0, 'data');
    $this->getJson("/api/v1/admin/exports/{$id}")->assertNotFound();
    $this->get("/api/v1/admin/exports/{$id}/download")->assertNotFound();

    Sanctum::actingAs(staffWithPermissions(['exports.download_all']));
    $this->getJson('/api/v1/admin/exports')->assertOk()->assertJsonCount(1, 'data');
    $this->get("/api/v1/admin/exports/{$id}/download")->assertOk();
});

test('not-ready exports are 409, expired ones 410, and the expiry job deletes files', function () {
    $staff = staffWithPermissions(['analytics.users', 'exports.create']);
    Sanctum::actingAs($staff);
    $queued = new ReportExport(['report_key' => 'users', 'format' => 'csv', 'filters' => []]);
    $queued->forceFill(['requested_by' => $staff->id, 'status' => 'queued', 'disk' => 'private'])->save();
    $this->get("/api/v1/admin/exports/{$queued->id}/download")->assertStatus(409)->assertJsonPath('code', 'export_not_ready');

    $id = $this->postJson('/api/v1/admin/exports', ['report' => 'users', 'format' => 'csv'])->json('data.id');
    $export = ReportExport::query()->findOrFail($id);
    $path = $export->path;
    $this->travel(8)->days();

    $this->get("/api/v1/admin/exports/{$id}/download")->assertStatus(410)->assertJsonPath('code', 'export_expired');
    $this->artisan('exports:expire')->assertSuccessful();
    expect($export->refresh()->status)->toBe('expired')
        ->and($export->path)->toBeNull();
    Storage::disk('private')->assertMissing($path);
});

test('students cannot reach exports', function () {
    Sanctum::actingAs(User::factory()->create()->assignRole('tenant'));

    $this->getJson('/api/v1/admin/exports')->assertForbidden();
    $this->postJson('/api/v1/admin/exports', ['report' => 'users', 'format' => 'csv'])->assertForbidden();
});

test('large exports stream every row across chunks', function () {
    $roleId = Role::findByName('tenant')->id;
    $now = now();
    foreach (array_chunk(range(1, 1200), 400) as $chunk) {
        $ids = [];
        foreach ($chunk as $n) {
            $ids[] = DB::table('users')->insertGetId([
                'name' => "Student {$n}", 'email' => "bulk{$n}@example.test", 'password' => 'x', 'status' => 'active', 'created_at' => $now, 'updated_at' => $now,
            ]);
        }
        DB::table('model_has_roles')->insert(array_map(fn (int $id): array => ['role_id' => $roleId, 'model_type' => 'user', 'model_id' => $id], $ids));
    }
    Sanctum::actingAs(staffWithPermissions(['analytics.users', 'exports.create']));

    $id = $this->postJson('/api/v1/admin/exports', ['report' => 'users', 'format' => 'csv', 'filters' => ['role' => 'tenant']])->json('data.id');

    $export = ReportExport::query()->findOrFail($id);
    expect($export->row_count)->toBe(1200)
        ->and(substr_count(Storage::disk('private')->get($export->path), "\n"))->toBe(1201);
});
