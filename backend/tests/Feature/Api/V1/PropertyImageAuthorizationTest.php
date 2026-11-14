<?php

use App\Models\Property;
use App\Models\PropertyImage;
use Database\Seeders\RoleAndPermissionSeeder;
use Illuminate\Support\Facades\Storage;
use Laravel\Sanctum\Sanctum;

beforeEach(function () {
    if (! function_exists('imagecreatetruecolor')) {
        $this->markTestSkipped('The PHP GD extension (php-gd) is required for image tests.');
    }
    Storage::fake('public');
    config(['media.disk' => 'public']);
    $this->seed(RoleAndPermissionSeeder::class);
    $this->landlordA = userWithRole('landlord');
    $this->landlordB = userWithRole('landlord');
    $this->propertyA = Property::factory()->ownedBy($this->landlordA)->create();
    $this->propertyA2 = Property::factory()->ownedBy($this->landlordA)->create();

    Sanctum::actingAs($this->landlordA);
    foreach ([$this->propertyA, $this->propertyA2] as $property) {
        $this->post("/api/v1/landlord/properties/{$property->id}/images", [
            'images' => [fakeUpload('a.jpg', imageBytes(900, 700)), fakeUpload('b.jpg', imageBytes(900, 700))],
        ], ['Accept' => 'application/json'])->assertCreated();
    }
    $this->imagesA = PropertyImage::where('property_id', $this->propertyA->id)->orderBy('sort_order')->pluck('id')->all();
    $this->imageA2 = PropertyImage::where('property_id', $this->propertyA2->id)->value('id');
    $this->base = "/api/v1/landlord/properties/{$this->propertyA->id}/images";
});

/** Scenario 1 applied to images: landlord B cannot read or change landlord A's images. */
test('landlord B gets 404 on every image operation of landlord A and nothing changes', function () {
    Sanctum::actingAs($this->landlordB);
    [$first, $second] = $this->imagesA;
    $filesBefore = Storage::disk('public')->allFiles();

    $this->getJson($this->base)->assertNotFound();
    $this->post($this->base, ['images' => [fakeUpload('evil.jpg', imageBytes(900, 700))]], ['Accept' => 'application/json'])->assertNotFound();
    $this->putJson("{$this->base}/order", ['ids' => [$second, $first]])->assertNotFound();
    $this->patchJson("{$this->base}/{$first}", ['alt_text' => 'hijack'])->assertNotFound();
    $this->postJson("{$this->base}/{$second}/cover")->assertNotFound();
    $this->deleteJson("{$this->base}/{$first}")->assertNotFound();

    expect(Storage::disk('public')->allFiles())->toBe($filesBefore)
        ->and(PropertyImage::where('property_id', $this->propertyA->id)->count())->toBe(2)
        ->and(PropertyImage::find($first)->is_cover)->toBeTrue()
        ->and(PropertyImage::find($first)->alt_text)->toBeNull();
});

test('an image of another property is a 404 even for its own landlord', function () {
    Sanctum::actingAs($this->landlordA);

    // $imageA2 belongs to propertyA2, but is addressed through propertyA
    $this->patchJson("{$this->base}/{$this->imageA2}", ['alt_text' => 'wrong property'])->assertNotFound();
    $this->postJson("{$this->base}/{$this->imageA2}/cover")->assertNotFound();
    $this->deleteJson("{$this->base}/{$this->imageA2}")->assertNotFound();

    expect(PropertyImage::find($this->imageA2))->not->toBeNull()
        ->and(PropertyImage::find($this->imageA2)->alt_text)->toBeNull();
});

test('a reorder cannot smuggle in an image of another property', function () {
    Sanctum::actingAs($this->landlordA);
    [$first, $second] = $this->imagesA;

    $this->putJson("{$this->base}/order", ['ids' => [$second, $first, $this->imageA2]])->assertStatus(422);
    $this->putJson("{$this->base}/order", ['ids' => [$second, $this->imageA2]])->assertStatus(422);

    expect(PropertyImage::find($this->imageA2)->sort_order)->toBe(1);
});

test('the owner can manage their own images', function () {
    Sanctum::actingAs($this->landlordA);
    [$first, $second] = $this->imagesA;

    $this->getJson($this->base)->assertOk()->assertJsonCount(2, 'data');
    $this->postJson("{$this->base}/{$second}/cover")->assertOk();
    $this->deleteJson("{$this->base}/{$first}")->assertNoContent();
});

test('tenants and platform owners get 403 on landlord image endpoints', function () {
    $first = $this->imagesA[0];
    $calls = fn () => [
        ['getJson', $this->base, []],
        ['postJson', $this->base, ['images' => []]],
        ['putJson', "{$this->base}/order", ['ids' => [$first]]],
        ['patchJson', "{$this->base}/{$first}", ['alt_text' => 'x']],
        ['postJson', "{$this->base}/{$first}/cover", []],
        ['deleteJson', "{$this->base}/{$first}", []],
    ];

    foreach (['tenant', 'platform_owner'] as $role) {
        Sanctum::actingAs(userWithRole($role));
        foreach ($calls() as [$method, $url, $data]) {
            $this->{$method}($url, $data)->assertStatus(403);
        }
    }
    expect(PropertyImage::where('property_id', $this->propertyA->id)->count())->toBe(2);
});

test('unauthenticated requests are rejected with 401', function () {
    // a fresh application instance has no acting user
    $this->refreshApplication();

    $this->getJson($this->base)->assertStatus(401)->assertJsonPath('code', 'unauthenticated');
    $this->post($this->base, [], ['Accept' => 'application/json'])->assertStatus(401);
    $this->deleteJson("{$this->base}/{$this->imagesA[0]}")->assertStatus(401);
});

test('platform owners can see images through the read-only admin view', function () {
    Sanctum::actingAs(userWithRole('platform_owner'));

    $this->getJson("/api/v1/admin/properties/{$this->propertyA->id}")
        ->assertOk()->assertJsonCount(2, 'data.images')->assertJsonPath('data.images.0.is_cover', true);
});
