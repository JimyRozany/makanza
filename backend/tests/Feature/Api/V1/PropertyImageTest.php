<?php

use App\Enums\RecordStatus;
use App\Models\Property;
use App\Models\PropertyImage;
use App\Models\PropertyUnit;
use Database\Seeders\RoleAndPermissionSeeder;
use Illuminate\Database\QueryException;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Laravel\Sanctum\Sanctum;

beforeEach(function () {
    if (! function_exists('imagecreatetruecolor')) {
        $this->markTestSkipped('The PHP GD extension (php-gd) is required for image tests.');
    }
    Storage::fake('public');
    config(['media.disk' => 'public']);
    $this->seed(RoleAndPermissionSeeder::class);
    $this->landlord = userWithRole('landlord');
    $this->property = Property::factory()->ownedBy($this->landlord)->create();
    Sanctum::actingAs($this->landlord);
    $this->url = "/api/v1/landlord/properties/{$this->property->id}/images";
});

function upload($test, array $files, array $extra = [])
{
    return $test->post($test->url, ['images' => $files] + $extra, ['Accept' => 'application/json']);
}

/** Inserts a JPEG APP1 segment right after the SOI marker. */
function jpegWithSegment(string $jpeg, string $payload): string
{
    return substr($jpeg, 0, 2)."\xFF\xE1".pack('n', 2 + strlen($payload)).$payload.substr($jpeg, 2);
}

test('first upload becomes the cover and files are stored under a generated path', function () {
    $response = upload($this, [fakeUpload('Holiday Photo.JPG', imageBytes())])
        ->assertCreated()
        ->assertJsonCount(1, 'data')
        ->assertJsonPath('data.0.is_cover', true)
        ->assertJsonPath('data.0.sort_order', 1)
        ->assertJsonPath('data.0.mime_type', 'image/jpeg')
        ->assertJsonPath('data.0.width', 1200);

    $image = PropertyImage::first();
    expect($image->path)->toMatch('#^properties/'.$this->property->id.'/[0-9a-f-]{36}\.jpg$#')
        ->and($image->path)->not->toContain('Holiday')
        ->and($image->original_name)->toBe('Holiday Photo.JPG')
        ->and($image->uploaded_by)->toBe($this->landlord->id);
    Storage::disk('public')->assertExists($image->path);
    expect($response->json('data.0.url'))->toContain($image->path);
});

test('later uploads are appended in order and never steal the cover', function () {
    upload($this, [fakeUpload('a.jpg', imageBytes()), fakeUpload('b.png', imageBytes(1000, 800, 'png'))])->assertCreated();
    upload($this, [fakeUpload('c.webp', imageBytes(900, 700, 'webp'))])->assertCreated();

    $images = PropertyImage::orderBy('sort_order')->get();
    expect($images->pluck('sort_order')->all())->toBe([1, 2, 3])
        ->and($images->pluck('is_cover')->all())->toBe([true, false, false])
        ->and($images->pluck('mime_type')->all())->toBe(['image/jpeg', 'image/png', 'image/webp']);
});

test('the extension comes from the real content, not the client file name', function () {
    upload($this, [fakeUpload('actually-a-png.jpg', imageBytes(1000, 800, 'png'))])->assertCreated();

    expect(PropertyImage::first()->path)->toEndWith('.png')->and(PropertyImage::first()->mime_type)->toBe('image/png');
});

test('large images are downscaled to the configured long side', function () {
    upload($this, [fakeUpload('big.jpg', imageBytes(3000, 2000))])
        ->assertCreated()->assertJsonPath('data.0.width', 2560)->assertJsonPath('data.0.height', 1707);

    $stored = getimagesizefromstring(Storage::disk('public')->get(PropertyImage::first()->path));
    expect([$stored[0], $stored[1]])->toBe([2560, 1707]);
});

test('files that are not valid JPEG, PNG or WebP images are rejected', function () {
    $svg = '<svg xmlns="http://www.w3.org/2000/svg" width="900" height="700"><script>alert(1)</script></svg>';
    $gif = (function () {
        $im = imagecreatetruecolor(900, 700);
        ob_start();
        imagegif($im);

        return (string) ob_get_clean();
    })();

    foreach ([
        'php-as-jpg' => fakeUpload('shell.jpg', '<?php system($_GET["c"]); ?>'),
        'svg' => fakeUpload('logo.svg', $svg),
        'svg-as-png' => fakeUpload('logo.png', $svg),
        'gif' => fakeUpload('anim.gif', $gif),
        'gif-as-jpg' => fakeUpload('anim.jpg', $gif),
        'text-as-jpg' => fakeUpload('notes.jpg', str_repeat('hello ', 500)),
        'pdf' => fakeUpload('doc.pdf', "%PDF-1.4\n%fake"),
    ] as $label => $file) {
        upload($this, [$file])->assertStatus(422)->assertJsonPath('code', 'validation_failed');
    }

    expect(PropertyImage::count())->toBe(0)->and(Storage::disk('public')->allFiles())->toBe([]);
});

test('a truncated or corrupted image is rejected', function () {
    $broken = substr(imageBytes(), 0, 300);

    upload($this, [fakeUpload('broken.jpg', $broken)])->assertStatus(422);
    expect(PropertyImage::count())->toBe(0);
});

test('size limits: too small, too many pixels, and over the file size cap', function () {
    upload($this, [fakeUpload('tiny.jpg', imageBytes(400, 300))])
        ->assertStatus(422)->assertJsonValidationErrors(['images.0']);

    // 600x800 portrait satisfies "long side >= 800 and short side >= 600"
    upload($this, [fakeUpload('portrait.jpg', imageBytes(600, 800))])->assertCreated();

    // header says 9000x9000: rejected from the header alone, before decoding (decompression-bomb guard)
    $ihdr = pack('N', 9000).pack('N', 9000)."\x08\x06\x00\x00\x00";
    $bomb = "\x89PNG\r\n\x1a\n".pack('N', 13).'IHDR'.$ihdr.pack('N', crc32('IHDR'.$ihdr));
    $response = upload($this, [fakeUpload('bomb.png', $bomb)])->assertStatus(422);
    expect($response->json('errors')['images.0'][0])->toBe('The image has too many pixels. Please upload a smaller image.');

    // over 5 MB
    upload($this, [UploadedFile::fake()->image('huge.jpg', 1000, 800)->size(6000)])
        ->assertStatus(422)->assertJsonValidationErrors(['images.0']);

    expect(PropertyImage::count())->toBe(1);
});

test('the pixel cap is configurable and applies to real images', function () {
    config(['media.max_pixels' => 500_000]);

    $response = upload($this, [fakeUpload('real.jpg', imageBytes(1200, 900))])->assertStatus(422);
    expect($response->json('errors')['images.0'][0])->toBe('The image has too many pixels. Please upload a smaller image.');
    upload($this, [fakeUpload('ok.jpg', imageBytes(800, 600))])->assertCreated();
});

test('a request with an invalid file stores nothing at all', function () {
    upload($this, [fakeUpload('ok.jpg', imageBytes()), fakeUpload('bad.jpg', '<?php ?>')])->assertStatus(422);
    upload($this, [fakeUpload('ok.jpg', imageBytes()), fakeUpload('tiny.jpg', imageBytes(300, 200))])
        ->assertStatus(422)->assertJsonValidationErrors(['images.1']);

    expect(PropertyImage::count())->toBe(0)->and(Storage::disk('public')->allFiles())->toBe([]);
});

test('per-request and per-property image limits are enforced atomically', function () {
    config(['media.max_per_request' => 2, 'media.max_per_property' => 3]);
    $bytes = imageBytes(800, 600);

    upload($this, [fakeUpload('1.jpg', $bytes), fakeUpload('2.jpg', $bytes), fakeUpload('3.jpg', $bytes)])
        ->assertStatus(422)->assertJsonValidationErrors(['images']);

    upload($this, [fakeUpload('1.jpg', $bytes), fakeUpload('2.jpg', $bytes)])->assertCreated();
    upload($this, [fakeUpload('3.jpg', $bytes), fakeUpload('4.jpg', $bytes)])
        ->assertStatus(422)->assertJsonPath('code', 'image_limit_exceeded');

    expect(PropertyImage::count())->toBe(2)->and(Storage::disk('public')->allFiles())->toHaveCount(2);
    upload($this, [fakeUpload('3.jpg', $bytes)])->assertCreated();
});

test('metadata and hidden payloads are removed by re-encoding', function () {
    $withExif = jpegWithSegment(imageBytes(), "Exif\0\0SECRET-GPS-MARKER-12.34,56.78");
    expect(str_contains($withExif, 'SECRET-GPS-MARKER'))->toBeTrue();
    $polyglot = imageBytes().'<?php system($_GET["cmd"]); ?>';

    upload($this, [fakeUpload('exif.jpg', $withExif), fakeUpload('poly.jpg', $polyglot)])->assertCreated();

    foreach (PropertyImage::all() as $image) {
        $stored = Storage::disk('public')->get($image->path);
        expect($stored)->not->toContain('SECRET-GPS-MARKER')->not->toContain('<?php');
        expect(getimagesizefromstring($stored))->not->toBeFalse();
    }
});

test('exif orientation is applied before metadata is stripped', function () {
    // orientation 6 = rotate 90° clockwise: a 1200x800 landscape photo is really 800x1200
    $tiff = "MM\x00\x2A\x00\x00\x00\x08"."\x00\x01"."\x01\x12\x00\x03\x00\x00\x00\x01\x00\x06\x00\x00"."\x00\x00\x00\x00";
    $jpeg = jpegWithSegment(imageBytes(1200, 800), "Exif\0\0".$tiff);

    upload($this, [fakeUpload('rotated.jpg', $jpeg)])
        ->assertCreated()->assertJsonPath('data.0.width', 800)->assertJsonPath('data.0.height', 1200);
})->skip(! function_exists('exif_read_data'), 'ext-exif is not installed');

test('an image can be attached to a unit of the same property only', function () {
    $unit = PropertyUnit::factory()->create(['property_id' => $this->property->id]);
    $foreignUnit = PropertyUnit::factory()->create();

    upload($this, [fakeUpload('a.jpg', imageBytes())], ['unit_id' => $unit->id])
        ->assertCreated()->assertJsonPath('data.0.unit_id', $unit->id);
    upload($this, [fakeUpload('b.jpg', imageBytes())], ['unit_id' => $foreignUnit->id])
        ->assertStatus(422)->assertJsonValidationErrors(['unit_id']);

    expect(PropertyImage::count())->toBe(1);
});

function seedImages($test, int $count = 3): array
{
    $files = [];
    foreach (range(1, $count) as $i) {
        $files[] = fakeUpload("p{$i}.jpg", imageBytes(900, 700));
    }
    upload($test, $files)->assertCreated();

    return PropertyImage::orderBy('sort_order')->pluck('id')->all();
}

test('images are listed in display order and can be reordered', function () {
    [$a, $b, $c] = seedImages($this);

    $this->putJson("{$this->url}/order", ['ids' => [$c, $a, $b]])
        ->assertOk()->assertJsonPath('data.0.id', $c)->assertJsonPath('data.1.id', $a)->assertJsonPath('data.2.id', $b);

    expect(collect($this->getJson($this->url)->json('data'))->pluck('id')->all())->toBe([$c, $a, $b]);
    // reordering does not move the cover
    expect(PropertyImage::find($a)->is_cover)->toBeTrue();
});

test('a reorder list must contain exactly the property images', function () {
    [$a, $b, $c] = seedImages($this);
    $other = Property::factory()->ownedBy($this->landlord)->create();
    $this->post("/api/v1/landlord/properties/{$other->id}/images", ['images' => [fakeUpload('o.jpg', imageBytes())]], ['Accept' => 'application/json'])->assertCreated();
    $foreignId = PropertyImage::where('property_id', $other->id)->value('id');

    foreach ([[$a, $b], [$a, $b, $c, $c], [$a, $b, $foreignId], [$a, $b, $c, $foreignId], []] as $ids) {
        $this->putJson("{$this->url}/order", ['ids' => $ids])->assertStatus(422);
    }

    expect(PropertyImage::where('property_id', $this->property->id)->orderBy('sort_order')->pluck('id')->all())->toBe([$a, $b, $c]);
});

test('exactly one cover exists and it can be changed', function () {
    [$a, $b] = seedImages($this, 2);

    $this->postJson("{$this->url}/{$b}/cover")->assertOk()->assertJsonPath('data.is_cover', true);

    expect(PropertyImage::find($a)->is_cover)->toBeFalse()
        ->and(PropertyImage::find($b)->is_cover)->toBeTrue()
        ->and(PropertyImage::where('property_id', $this->property->id)->where('is_cover', true)->count())->toBe(1);
});

test('the database itself refuses a second cover for the same property', function () {
    [$a, $b] = seedImages($this, 2);

    expect(fn () => PropertyImage::whereKey($b)->update(['is_cover' => true]))->toThrow(QueryException::class);
});

test('deleting the cover promotes the next image and removes the file after commit', function () {
    [$a, $b, $c] = seedImages($this);
    $coverPath = PropertyImage::find($a)->path;
    Storage::disk('public')->assertExists($coverPath);

    $this->deleteJson("{$this->url}/{$a}")->assertNoContent();

    Storage::disk('public')->assertMissing($coverPath);
    expect(PropertyImage::find($a))->toBeNull()
        ->and(PropertyImage::find($b)->is_cover)->toBeTrue()
        ->and(PropertyImage::find($c)->is_cover)->toBeFalse();

    // deleting a non-cover keeps the cover
    $this->deleteJson("{$this->url}/{$c}")->assertNoContent();
    expect(PropertyImage::find($b)->is_cover)->toBeTrue();

    // deleting the last image leaves the property without images, and uploading again restores a cover
    $this->deleteJson("{$this->url}/{$b}")->assertNoContent();
    expect(PropertyImage::count())->toBe(0)->and(Storage::disk('public')->allFiles())->toBe([]);
    upload($this, [fakeUpload('new.jpg', imageBytes())])->assertCreated()->assertJsonPath('data.0.is_cover', true);
});

test('alt text and unit can be updated', function () {
    [$a] = seedImages($this, 1);
    $unit = PropertyUnit::factory()->create(['property_id' => $this->property->id]);

    $this->patchJson("{$this->url}/{$a}", ['alt_text' => 'Living room', 'unit_id' => $unit->id])
        ->assertOk()->assertJsonPath('data.alt_text', 'Living room')->assertJsonPath('data.unit_id', $unit->id);
    $this->patchJson("{$this->url}/{$a}", ['alt_text' => str_repeat('x', 191)])->assertStatus(422);
    $this->patchJson("{$this->url}/{$a}", ['unit_id' => PropertyUnit::factory()->create()->id])->assertStatus(422);
    // the client cannot change server-controlled fields
    $this->patchJson("{$this->url}/{$a}", ['path' => 'evil.php', 'is_cover' => false, 'sort_order' => 99, 'alt_text' => 'ok'])->assertOk();

    $image = PropertyImage::find($a);
    expect($image->path)->not->toBe('evil.php')->and($image->is_cover)->toBeTrue()->and($image->sort_order)->toBe(1);
});

test('an archived property blocks image changes but still lists images', function () {
    [$a, $b] = seedImages($this, 2);
    $this->property->forceFill(['status' => RecordStatus::Archived])->save();

    upload($this, [fakeUpload('x.jpg', imageBytes())])->assertStatus(422)->assertJsonPath('code', 'property_archived');
    $this->putJson("{$this->url}/order", ['ids' => [$b, $a]])->assertStatus(422)->assertJsonPath('code', 'property_archived');
    $this->postJson("{$this->url}/{$b}/cover")->assertStatus(422)->assertJsonPath('code', 'property_archived');
    $this->patchJson("{$this->url}/{$a}", ['alt_text' => 'x'])->assertStatus(422)->assertJsonPath('code', 'property_archived');
    $this->deleteJson("{$this->url}/{$a}")->assertStatus(422)->assertJsonPath('code', 'property_archived');

    $this->getJson($this->url)->assertOk()->assertJsonCount(2, 'data');
    expect(PropertyImage::count())->toBe(2);
});

test('property responses include the cover image and images', function () {
    seedImages($this, 2);

    $this->getJson("/api/v1/landlord/properties/{$this->property->id}")
        ->assertOk()->assertJsonCount(2, 'data.images')->assertJsonPath('data.images.0.is_cover', true);

    $list = $this->getJson('/api/v1/landlord/properties')->assertOk();
    expect($list->json('data.0.cover_image.is_cover'))->toBeTrue();

    $empty = Property::factory()->ownedBy($this->landlord)->create();
    $row = collect($this->getJson('/api/v1/landlord/properties')->json('data'))->firstWhere('id', $empty->id);
    expect($row['cover_image'])->toBeNull();
});

test('uploads are rate limited to 20 per minute per user', function () {
    $bytes = imageBytes(800, 600);
    config(['media.max_per_property' => 100]);

    foreach (range(1, 20) as $i) {
        upload($this, [fakeUpload("{$i}.jpg", $bytes)])->assertCreated();
    }
    upload($this, [fakeUpload('21.jpg', $bytes)])->assertStatus(429);
});
