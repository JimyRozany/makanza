<?php

use App\Models\Property;
use App\Models\PropertyImage;
use App\Services\Media\ImageProcessor;
use Database\Seeders\RoleAndPermissionSeeder;
use Illuminate\Support\Facades\Storage;
use Laravel\Sanctum\Sanctum;

/** Does not need the GD extension itself: it simulates a server where GD is missing. */
test('uploads fail with a clear 503 when the GD extension is not available', function () {
    Storage::fake('public');
    config(['media.disk' => 'public']);
    $this->seed(RoleAndPermissionSeeder::class);
    $landlord = userWithRole('landlord');
    $property = Property::factory()->ownedBy($landlord)->create();
    Sanctum::actingAs($landlord);

    $this->app->instance(ImageProcessor::class, new class extends ImageProcessor
    {
        protected function gdAvailable(): bool
        {
            return false;
        }
    });

    // header-only PNG: enough for the MIME check, no GD needed to build it
    $ihdr = pack('N', 900).pack('N', 700)."\x08\x06\x00\x00\x00";
    $png = "\x89PNG\r\n\x1a\n".pack('N', 13).'IHDR'.$ihdr.pack('N', crc32('IHDR'.$ihdr));

    $this->post("/api/v1/landlord/properties/{$property->id}/images", [
        'images' => [fakeUpload('photo.png', $png)],
    ], ['Accept' => 'application/json'])
        ->assertStatus(503)
        ->assertJsonPath('code', 'image_processing_unavailable');

    expect(PropertyImage::count())->toBe(0)->and(Storage::disk('public')->allFiles())->toBe([]);
});
