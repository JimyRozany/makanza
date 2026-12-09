<?php

use App\Models\Property;
use App\Models\PropertyImage;
use App\Models\RentalContract;
use App\Models\ReportExport;
use Database\Seeders\RoleAndPermissionSeeder;
use Illuminate\Support\Facades\Storage;
use Laravel\Sanctum\Sanctum;

beforeEach(function () {
    Storage::fake('public');
    Storage::fake('private');
    config(['media.disk' => 'public']);
    $this->seed(RoleAndPermissionSeeder::class);

    $owner = userWithRole('landlord');
    $this->property = Property::factory()->ownedBy($owner)->create();
    Storage::disk('public')->put('properties/'.$this->property->id.'/a.jpg', 'img');
    $this->image = PropertyImage::query()->forceCreate([
        'property_id' => $this->property->id, 'uploaded_by' => $owner->id, 'disk' => 'public', 'path' => 'properties/'.$this->property->id.'/a.jpg',
        'original_name' => 'front.jpg', 'mime_type' => 'image/jpeg', 'size_bytes' => 3, 'width' => 10, 'height' => 10, 'sort_order' => 1, 'is_cover' => true,
    ]);
    $this->contract = RentalContract::factory()->create();
    Storage::disk('private')->put($this->contract->path, 'pdf');
    $this->export = (new ReportExport(['report_key' => 'users', 'format' => 'csv', 'filters' => []]))
        ->forceFill(['requested_by' => $owner->id, 'status' => 'ready', 'disk' => 'private', 'path' => 'exports/1/users.csv', 'size_bytes' => 5, 'expires_at' => now()->addDay()]);
    $this->export->save();
    Storage::disk('private')->put('exports/1/users.csv', 'a,b,c');
});

test('the catalog lists every kind without paths or URLs and filters by kind', function () {
    Sanctum::actingAs(staffWithPermissions(['files.view']));

    $response = $this->getJson('/api/v1/admin/files')->assertOk()->assertJsonPath('meta.total', 3);
    expect(collect($response->json('data'))->pluck('kind')->sort()->values()->all())->toBe(['contract', 'export', 'property_image'])
        ->and($response->getContent())->not->toContain('properties/')->not->toContain('contracts/')->not->toContain('exports/1');

    $this->getJson('/api/v1/admin/files?filter[kind]=contract')->assertOk()->assertJsonPath('meta.total', 1)
        ->assertJsonPath('data.0.deletable', false)->assertJsonPath('data.0.parent.type', 'rental');
    $this->getJson('/api/v1/admin/files?filter[kind]=nope')->assertUnprocessable();
    $this->deleteJson("/api/v1/admin/files/property_image/{$this->image->id}")->assertForbidden();
});

test('per-kind delete rules', function () {
    Sanctum::actingAs(staffWithPermissions(['files.view', 'files.delete']));

    $this->deleteJson("/api/v1/admin/files/contract/{$this->contract->id}")->assertUnprocessable()->assertJsonPath('code', 'file_not_deletable');
    $this->deleteJson("/api/v1/admin/files/export/{$this->export->id}")->assertUnprocessable()->assertJsonPath('code', 'file_not_deletable');
    $this->deleteJson('/api/v1/admin/files/bogus/1')->assertNotFound();

    $this->deleteJson("/api/v1/admin/files/property_image/{$this->image->id}")->assertNoContent();
    expect(PropertyImage::query()->find($this->image->id))->toBeNull();
    Storage::disk('public')->assertMissing('properties/'.$this->property->id.'/a.jpg');

    $this->travel(2)->days();
    $this->deleteJson("/api/v1/admin/files/export/{$this->export->id}")->assertNoContent();
    expect($this->export->refresh()->status)->toBe('expired');
    Storage::disk('private')->assertMissing('exports/1/users.csv');
    $this->assertDatabaseHas('audit_logs', ['action' => 'file.deleted']);
});

test('orphan cleanup removes only old unreferenced files', function () {
    Storage::disk('private')->put('support/9/lost.pdf', 'x');
    $this->travel(2)->days();
    Storage::disk('private')->put('maintenance/9/new.jpg', 'x');
    touch(Storage::disk('private')->path('maintenance/9/new.jpg'), now()->getTimestamp()); // mtime ignores time travel

    $this->artisan('files:cleanup-orphans --dry-run')->expectsOutputToContain('1 orphan file(s) found.')->assertSuccessful();
    Storage::disk('private')->assertExists('support/9/lost.pdf');

    $this->artisan('files:cleanup-orphans')->assertSuccessful();
    Storage::disk('private')->assertMissing('support/9/lost.pdf');
    Storage::disk('private')->assertExists('maintenance/9/new.jpg');
    Storage::disk('private')->assertExists($this->contract->path);
    Storage::disk('public')->assertExists('properties/'.$this->property->id.'/a.jpg');
});
