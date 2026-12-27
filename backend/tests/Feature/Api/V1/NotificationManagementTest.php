<?php

use App\Jobs\SendNotificationBroadcast;
use App\Models\AlertSubscription;
use App\Models\NotificationBroadcast;
use App\Models\NotificationDelivery;
use App\Models\NotificationTemplate;
use App\Models\StudentProfile;
use App\Models\University;
use App\Models\User;
use App\Services\NotificationBroadcastService;
use App\Services\SystemAlertService;
use Database\Seeders\NotificationTemplateSeeder;
use Database\Seeders\RoleAndPermissionSeeder;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\RateLimiter;
use Laravel\Sanctum\Sanctum;

beforeEach(function () {
    $this->seed([RoleAndPermissionSeeder::class, NotificationTemplateSeeder::class]);
    $this->sender = staffWithPermissions(['notifications.view', 'notifications.send']);
    $this->student = userWithRole('tenant');
    $this->owner = userWithRole('landlord');
    RateLimiter::for('broadcasts', fn () => Limit::none()); // the throttle test re-enables the real limit
});

function bcPayload(array $over = []): array
{
    return array_merge([
        'title' => 'Hello', 'body' => 'Hi {{name}}', 'channels' => ['database'], 'audience' => ['roles' => ['tenant']],
    ], $over);
}

test('scenario 26: non-staff and staff without permission cannot use notification admin endpoints', function () {
    foreach ([$this->student, $this->owner, staffWithPermissions(['dashboard.view'])] as $user) {
        Sanctum::actingAs($user);
        $this->getJson('/api/v1/admin/notifications/broadcasts')->assertForbidden();
        $this->postJson('/api/v1/admin/notifications/broadcasts', bcPayload())->assertForbidden();
        $this->getJson('/api/v1/admin/notification-templates')->assertForbidden();
        $this->getJson('/api/v1/admin/alert-subscriptions')->assertForbidden();
    }
    // send without view, view without send
    Sanctum::actingAs(staffWithPermissions(['notifications.view']));
    $this->postJson('/api/v1/admin/notifications/broadcasts', bcPayload())->assertForbidden();
    Sanctum::actingAs(staffWithPermissions(['notifications.send']));
    $this->getJson('/api/v1/admin/notifications/broadcasts')->assertForbidden();
    expect(NotificationBroadcast::count())->toBe(0);
});

test('a broadcast reaches only the targeted active students, with per-user rendering and delivery history', function () {
    $other = userWithRole('tenant');
    $blocked = userWithRole('tenant');
    $blocked->forceFill(['status' => 'blocked'])->save();

    Sanctum::actingAs($this->sender);
    $id = $this->postJson('/api/v1/admin/notifications/broadcasts', bcPayload(['channels' => ['database', 'email']]))
        ->assertStatus(202)->json('data.id');

    $broadcast = NotificationBroadcast::findOrFail($id);
    expect($broadcast->status)->toBe('sent')->and($broadcast->recipients_count)->toBe(2);
    expect($this->student->notifications()->count())->toBe(1)
        ->and($this->student->notifications()->first()->data['body'])->toBe('Hi '.$this->student->name)
        ->and($this->owner->notifications()->count())->toBe(0)
        ->and($blocked->notifications()->count())->toBe(0);

    $deliveries = $this->getJson("/api/v1/admin/notifications/broadcasts/{$id}/deliveries")->assertOk();
    expect($deliveries->json('data'))->toHaveCount(4);
    expect(NotificationDelivery::where(['channel' => 'email', 'status' => 'skipped'])->count())->toBe(2)
        ->and(NotificationDelivery::where(['channel' => 'database', 'status' => 'sent'])->whereNotNull('notification_id')->count())->toBe(2);
    $this->getJson('/api/v1/admin/notifications/broadcasts?filter[status]=sent')->assertOk()->assertJsonCount(1, 'data');
});

test('resend is idempotent: running the job again creates no duplicate notifications', function () {
    Sanctum::actingAs($this->sender);
    $id = $this->postJson('/api/v1/admin/notifications/broadcasts', bcPayload())->assertStatus(202)->json('data.id');

    NotificationBroadcast::whereKey($id)->update(['status' => 'queued']);
    app(NotificationBroadcastService::class)->send($id);
    app(NotificationBroadcastService::class)->send($id); // already sent → no-op

    expect($this->student->notifications()->count())->toBe(1)
        ->and(NotificationDelivery::where('notification_broadcast_id', $id)->count())->toBe(1);
});

test('audience validation and the recipients guard', function () {
    Sanctum::actingAs($this->sender);
    $this->postJson('/api/v1/admin/notifications/broadcasts', bcPayload(['audience' => ['roles' => ['platform_owner']]]))->assertStatus(422);
    $this->postJson('/api/v1/admin/notifications/broadcasts', bcPayload(['audience' => ['status' => 'active']]))->assertStatus(422); // no criterion
    $this->postJson('/api/v1/admin/notifications/broadcasts', bcPayload(['audience' => ['user_ids' => [999999]]]))->assertStatus(422); // matches nobody
    $this->postJson('/api/v1/admin/notifications/broadcasts', bcPayload(['channels' => ['sms']]))->assertStatus(422);
    $this->postJson('/api/v1/admin/notifications/broadcasts', bcPayload(['body' => 'Hi {{secret}}']))->assertStatus(422);
    $this->postJson('/api/v1/admin/notifications/broadcasts', bcPayload(['scheduled_at' => now()->subHour()->toIso8601String()]))->assertStatus(422);

    config(['notifications.max_recipients' => 1]);
    userWithRole('tenant');
    $this->postJson('/api/v1/admin/notifications/broadcasts', bcPayload())->assertStatus(422)->assertJsonPath('code', 'too_many_recipients');
    expect(NotificationBroadcast::count())->toBe(0);
});

test('university audience targets only students of that university', function () {
    $uni = University::query()->create(['name' => 'Uni A', 'slug' => 'uni-a', 'is_active' => true]);
    $profile = new StudentProfile;
    $profile->forceFill(['user_id' => $this->student->id, 'university_id' => $uni->id])->save();
    $stranger = userWithRole('tenant');

    Sanctum::actingAs($this->sender);
    $this->postJson('/api/v1/admin/notifications/broadcasts', bcPayload(['audience' => ['university_id' => $uni->id]]))->assertStatus(202);
    expect($this->student->notifications()->count())->toBe(1)->and($stranger->notifications()->count())->toBe(0);
});

test('scheduled broadcasts wait for the scheduler and can be cancelled only before sending', function () {
    Queue::fake();
    Sanctum::actingAs($this->sender);
    $id = $this->postJson('/api/v1/admin/notifications/broadcasts', bcPayload(['scheduled_at' => now()->addHour()->toIso8601String()]))
        ->assertStatus(202)->assertJsonPath('data.status', 'scheduled')->json('data.id');
    Queue::assertNothingPushed();

    $this->travel(2)->hours();
    expect(app(NotificationBroadcastService::class)->dueScheduledIds())->toBe([$id]);
    $this->artisan('notifications:dispatch-scheduled')->assertSuccessful();
    Queue::assertPushed(SendNotificationBroadcast::class, 1);
    $this->travelBack();

    $this->postJson("/api/v1/admin/notifications/broadcasts/{$id}/cancel")->assertOk()->assertJsonPath('data.status', 'cancelled');
    $this->postJson("/api/v1/admin/notifications/broadcasts/{$id}/cancel")->assertStatus(422);
    app(NotificationBroadcastService::class)->send($id);
    expect($this->student->notifications()->count())->toBe(0);
});

test('broadcasts are throttled', function () {
    RateLimiter::for('broadcasts', fn ($request) => Limit::perMinute(5)->by($request->user()->id));
    Sanctum::actingAs($this->sender);
    for ($i = 0; $i < 5; $i++) {
        $this->postJson('/api/v1/admin/notifications/broadcasts', bcPayload())->assertStatus(202);
    }
    $this->postJson('/api/v1/admin/notifications/broadcasts', bcPayload())->assertStatus(429);
});

test('templates: whitelist validation, uniqueness, immutability of identity and localized broadcast content', function () {
    $manager = staffWithPermissions(['notification_templates.manage']);
    Sanctum::actingAs($manager);

    $this->getJson('/api/v1/admin/notification-templates?filter[locale]=ar')->assertOk()->assertJsonCount(3, 'data');
    $payload = ['key' => 'booking.accepted', 'channel' => 'database', 'locale' => 'en', 'subject' => 'Accepted', 'body' => 'Hi {{name}}, {{listing_title}} is yours.'];
    $id = $this->postJson('/api/v1/admin/notification-templates', $payload)->assertCreated()->assertJsonPath('data.is_system', false)->json('data.id');
    $this->postJson('/api/v1/admin/notification-templates', $payload)->assertStatus(422);
    $this->postJson('/api/v1/admin/notification-templates', ['body' => 'Hi {{password}}'] + $payload)->assertStatus(422);
    $this->postJson('/api/v1/admin/notification-templates', ['key' => 'made.up'] + $payload)->assertStatus(422);
    $this->postJson('/api/v1/admin/notification-templates', ['channel' => 'email', 'subject' => null, 'locale' => 'ar'] + $payload)->assertStatus(422);

    $this->patchJson("/api/v1/admin/notification-templates/{$id}", ['body' => 'Updated {{name}}'])->assertOk()->assertJsonPath('data.body', 'Updated {{name}}');
    $this->patchJson("/api/v1/admin/notification-templates/{$id}", ['key' => 'booking.requested'])->assertStatus(422);
    $this->patchJson("/api/v1/admin/notification-templates/{$id}", ['body' => 'Bad {{nope}}'])->assertStatus(422);
    $this->deleteJson("/api/v1/admin/notification-templates/{$id}")->assertStatus(405);
    $this->getJson('/api/v1/admin/notification-templates/999999')->assertNotFound();

    // Localized content: an Arabic user receives the Arabic system template when template_id is set.
    $this->student->forceFill(['locale' => 'ar'])->save();
    $templateId = NotificationTemplate::where(['key' => 'broadcast.announcement', 'locale' => 'ar'])->value('id');
    Sanctum::actingAs($this->sender);
    $this->postJson('/api/v1/admin/notifications/broadcasts', bcPayload(['template_id' => $templateId]))->assertStatus(202);
    expect($this->student->notifications()->first()->data['title'])->toContain('رسالة من');
    $this->postJson('/api/v1/admin/notifications/broadcasts', bcPayload(['template_id' => NotificationTemplate::where('key', 'payment.overdue')->value('id')]))->assertStatus(422);
});

test('alert subscriptions default on, can be toggled, and system alerts respect them', function () {
    $a = staffWithPermissions(['alerts.receive']);
    $b = staffWithPermissions(['alerts.receive']);

    Sanctum::actingAs($a);
    $this->getJson('/api/v1/admin/alert-subscriptions')->assertOk()->assertJsonPath('data.0.enabled', true);
    $this->putJson('/api/v1/admin/alert-subscriptions', ['subscriptions' => ['listing_pending_review' => false]])->assertOk();
    $this->putJson('/api/v1/admin/alert-subscriptions', ['subscriptions' => ['nope' => true]])->assertStatus(422);
    $this->putJson('/api/v1/admin/alert-subscriptions', ['subscriptions' => ['payment_overdue' => 'maybe']])->assertStatus(422);
    expect(AlertSubscription::where('user_id', $a->id)->count())->toBe(1);

    $count = app(SystemAlertService::class)->raise('listing_pending_review', 'Listing', 'A listing is waiting for review.');
    expect($count)->toBe(1)->and($a->notifications()->count())->toBe(0)->and($b->notifications()->count())->toBe(1);

    expect(fn () => app(SystemAlertService::class)->raise('unknown', 'x', 'y'))->toThrow(InvalidArgumentException::class);
});
