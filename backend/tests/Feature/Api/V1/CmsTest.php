<?php

use App\Models\Banner;
use App\Models\CmsPage;
use App\Models\ContactMessage;
use App\Models\Faq;
use Database\Seeders\CmsSeeder;
use Database\Seeders\RoleAndPermissionSeeder;
use Illuminate\Support\Facades\Storage;
use Laravel\Sanctum\Sanctum;

beforeEach(function () {
    $this->seed([RoleAndPermissionSeeder::class, CmsSeeder::class]);
});

test('drafts are not public; published pages are localized and render Markdown safely', function () {
    $this->getJson('/api/v1/cms/pages/privacy')->assertNotFound();

    Sanctum::actingAs(staffWithPermissions(['cms_pages.manage']));
    $id = CmsPage::query()->where('key', 'privacy')->value('id');
    $this->patchJson("/api/v1/admin/cms-pages/{$id}", ['status' => 'published'])->assertUnprocessable()->assertJsonPath('code', 'cms_page_empty');
    $this->patchJson("/api/v1/admin/cms-pages/{$id}", [
        'body' => "# Privacy\n\nWe keep **little** data. <script>alert(1)</script> [x](javascript:alert(1))",
        'translations' => ['ar' => ['title' => 'سياسة الخصوصية', 'body' => '# الخصوصية']],
        'status' => 'published',
    ])->assertOk()->assertJsonPath('data.status', 'published');

    $en = $this->getJson('/api/v1/cms/pages/privacy')->assertOk();
    expect($en->json('data.body_html'))->toContain('<h1>Privacy</h1>', '<strong>little</strong>', '&lt;script&gt;')
        ->not->toContain('<script>')->not->toContain('javascript:');
    $this->getJson('/api/v1/cms/pages/privacy', ['Accept-Language' => 'ar'])->assertOk()
        ->assertJsonPath('data.title', 'سياسة الخصوصية')->assertJsonPath('data.body_html', "<h1>الخصوصية</h1>\n");
});

test('custom pages can be created and deleted; system pages cannot', function () {
    Sanctum::actingAs(staffWithPermissions(['cms_pages.manage']));
    $id = $this->postJson('/api/v1/admin/cms-pages', ['slug' => 'how-to-pay', 'title' => 'How to pay', 'body' => 'Text', 'status' => 'published'])
        ->assertCreated()->assertJsonPath('data.type', 'custom')->json('data.id');
    $this->getJson('/api/v1/cms/pages/how-to-pay')->assertOk();
    $this->postJson('/api/v1/admin/cms-pages', ['slug' => 'terms', 'title' => 'X'])->assertUnprocessable();
    $this->postJson('/api/v1/admin/cms-pages', ['slug' => 'Bad Slug', 'title' => 'X'])->assertUnprocessable();

    $terms = CmsPage::query()->where('key', 'terms')->value('id');
    $this->deleteJson("/api/v1/admin/cms-pages/{$terms}")->assertUnprocessable()->assertJsonPath('code', 'cms_page_system');
    $this->patchJson("/api/v1/admin/cms-pages/{$terms}", ['slug' => 'other'])->assertUnprocessable();
    $this->deleteJson("/api/v1/admin/cms-pages/{$id}")->assertNoContent();
    $this->assertDatabaseHas('audit_logs', ['action' => 'cms_page.deleted']);
});

test('faqs: crud, reorder, public list only active and localized', function () {
    Sanctum::actingAs(staffWithPermissions(['faqs.manage']));
    $seeded = Faq::query()->count();
    $id = $this->postJson('/api/v1/admin/faqs', ['question' => 'Q?', 'answer' => 'A.', 'translations' => ['ar' => ['question' => 'س؟', 'answer' => 'ج.']]])
        ->assertCreated()->assertJsonPath('data.sort_order', $seeded + 1)->json('data.id');
    $ids = Faq::query()->orderBy('sort_order')->pluck('id')->all();
    $reordered = array_reverse($ids);
    $this->putJson('/api/v1/admin/faqs/order', ['ids' => $reordered])->assertOk()->assertJsonPath('data.0.id', $id);
    $this->putJson('/api/v1/admin/faqs/order', ['ids' => [$id]])->assertUnprocessable();

    $this->getJson('/api/v1/faqs', ['Accept-Language' => 'ar'])->assertOk()->assertJsonPath('data.0.question', 'س؟')->assertJsonCount($seeded + 1, 'data');
    $this->patchJson("/api/v1/admin/faqs/{$id}", ['is_active' => false])->assertOk();
    $this->getJson('/api/v1/faqs')->assertOk()->assertJsonCount($seeded, 'data');
    $this->deleteJson("/api/v1/admin/faqs/{$id}")->assertNoContent();
});

test('banners: image is re-encoded, links are validated, only live banners are public', function () {
    if (! function_exists('imagecreatetruecolor')) {
        $this->markTestSkipped('The PHP GD extension is required for image tests.');
    }
    Storage::fake('public');
    config(['media.disk' => 'public']);
    Sanctum::actingAs(staffWithPermissions(['banners.manage']));

    $base = ['type' => 'banner', 'title' => 'Welcome', 'placement' => 'home_hero'];
    $this->post('/api/v1/admin/banners', $base + ['image' => fakeUpload('x.txt', 'not an image')], ['Accept' => 'application/json'])->assertUnprocessable();
    $this->post('/api/v1/admin/banners', $base + ['link_url' => '//evil.example', 'image' => fakeUpload('a.jpg', imageBytes(1200, 800))], ['Accept' => 'application/json'])
        ->assertUnprocessable()->assertJsonValidationErrors('link_url');
    $id = $this->post('/api/v1/admin/banners', $base + ['link_url' => '/en/search', 'image' => fakeUpload('a.jpg', imageBytes(1200, 800))], ['Accept' => 'application/json'])
        ->assertCreated()->json('data.id');
    $path = Banner::query()->findOrFail($id)->image_path;
    Storage::disk('public')->assertExists($path);

    $this->getJson('/api/v1/banners?filter[placement]=home_hero')->assertOk()->assertJsonCount(1, 'data')->assertJsonPath('data.0.title', 'Welcome');
    $this->patchJson("/api/v1/admin/banners/{$id}", ['starts_at' => now()->addDay()->toIso8601String()])->assertOk();
    $this->getJson('/api/v1/banners')->assertOk()->assertJsonCount(0, 'data');

    $this->deleteJson("/api/v1/admin/banners/{$id}")->assertNoContent();
    Storage::disk('public')->assertMissing($path);
});

test('contact form: validation, honeypot to spam, throttle, admin handling', function () {
    $this->postJson('/api/v1/contact-messages', ['name' => 'A', 'email' => 'bad', 'message' => 'short'])->assertUnprocessable();
    $this->postJson('/api/v1/contact-messages', ['name' => 'Sara', 'email' => 'sara@example.test', 'phone' => '+201001234567', 'subject' => 'Listing', 'message' => 'I have a question about a room.'])->assertCreated();
    $this->postJson('/api/v1/contact-messages', ['name' => 'Bot', 'email' => 'bot@example.test', 'message' => 'Buy cheap things now!!', 'website' => 'http://spam'])->assertCreated();
    expect(ContactMessage::query()->pluck('status')->all())->toBe(['new', 'spam']);
    foreach (range(1, 2) as $i) { // 5 per minute per IP, the invalid request counts too
        $this->postJson('/api/v1/contact-messages', ['name' => 'X', 'email' => 'x@example.test', 'message' => 'Hello there friend']);
    }
    $this->postJson('/api/v1/contact-messages', ['name' => 'X', 'email' => 'x@example.test', 'message' => 'Hello there friend'])->assertStatus(429);

    $first = ContactMessage::query()->orderBy('id')->firstOrFail();
    Sanctum::actingAs(staffWithPermissions(['contact_messages.manage']));
    $this->getJson('/api/v1/admin/contact-messages?filter[status]=new')->assertOk()->assertJsonPath('meta.total', 3);
    $this->getJson("/api/v1/admin/contact-messages/{$first->id}")->assertOk()->assertJsonPath('data.status', 'read')->assertJsonPath('data.phone', '+201001234567');
    $this->postJson("/api/v1/admin/contact-messages/{$first->id}/status", ['status' => 'replied'])->assertOk()->assertJsonPath('data.status', 'replied');
});

test('cms admin endpoints need their permissions', function () {
    Sanctum::actingAs(userWithRole('support_agent'));
    $this->getJson('/api/v1/admin/cms-pages')->assertForbidden();
    $this->getJson('/api/v1/admin/faqs')->assertForbidden();
    $this->getJson('/api/v1/admin/banners')->assertForbidden();
    $this->getJson('/api/v1/admin/contact-messages')->assertOk();
});
