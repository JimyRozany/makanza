<?php

use App\Contracts\PushSender;
use App\Models\DeviceToken;
use App\Models\NotificationBroadcast;
use App\Models\Setting;
use App\Services\Push\LogPushSender;
use App\Services\Push\NullPushSender;
use Database\Seeders\RoleAndPermissionSeeder;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\RateLimiter;
use Laravel\Sanctum\Sanctum;

beforeEach(function () {
    $this->seed(RoleAndPermissionSeeder::class);
    $this->student = userWithRole('tenant');
    $this->owner = userWithRole('landlord');
});

function devPayload(array $over = []): array
{
    return array_merge(['platform' => 'android', 'token' => 'fcm-token-'.str_repeat('a', 40), 'device_name' => 'Pixel 8', 'app_version' => '1.0.0', 'locale' => 'ar'], $over);
}

test('registering a device is idempotent on the token and never exposes or stores it in clear text', function () {
    Sanctum::actingAs($this->student);
    $first = $this->postJson('/api/v1/devices', devPayload())->assertCreated()
        ->assertJsonMissingPath('data.token')->assertJsonPath('data.platform', 'android');
    $id = $first->json('data.id');

    $this->postJson('/api/v1/devices', devPayload(['device_name' => 'Pixel 8 Pro']))->assertOk()
        ->assertJsonPath('data.id', $id)->assertJsonPath('data.device_name', 'Pixel 8 Pro');
    expect(DeviceToken::count())->toBe(1);

    $raw = DB::table('device_tokens')->first();
    expect($raw->token)->not->toBe(devPayload()['token'])
        ->and($raw->token_hash)->toBe(hash('sha256', devPayload()['token']))
        ->and(DeviceToken::first()->token)->toBe(devPayload()['token']);
    expect(json_encode($first->json()))->not->toContain(devPayload()['token']);
});

test('listing returns only the caller\'s active devices', function () {
    Sanctum::actingAs($this->student);
    $this->postJson('/api/v1/devices', devPayload())->assertCreated();
    $this->postJson('/api/v1/devices', devPayload(['token' => 'ios-token-'.str_repeat('b', 30), 'platform' => 'ios']))->assertCreated();
    Sanctum::actingAs($this->owner);
    $this->postJson('/api/v1/devices', devPayload(['token' => 'owner-token-'.str_repeat('c', 30)]))->assertCreated();

    $this->getJson('/api/v1/devices')->assertOk()->assertJsonCount(1, 'data');
    Sanctum::actingAs($this->student);
    $this->getJson('/api/v1/devices')->assertOk()->assertJsonCount(2, 'data');
});

test('scenario 26: another user can neither register nor delete someone else\'s device token (404)', function () {
    Sanctum::actingAs($this->student);
    $id = $this->postJson('/api/v1/devices', devPayload())->assertCreated()->json('data.id');

    Sanctum::actingAs($this->owner);
    $this->postJson('/api/v1/devices', devPayload())->assertNotFound();
    $this->deleteJson("/api/v1/devices/{$id}")->assertNotFound();
    $this->deleteJson('/api/v1/devices/999999')->assertNotFound();
    expect(DeviceToken::first()->user_id)->toBe($this->student->id)->and(DeviceToken::first()->revoked_at)->toBeNull();
});

test('deleting revokes the device (idempotent) and registering again reactivates it', function () {
    Sanctum::actingAs($this->student);
    $id = $this->postJson('/api/v1/devices', devPayload())->assertCreated()->json('data.id');

    $this->deleteJson("/api/v1/devices/{$id}")->assertNoContent();
    $this->deleteJson("/api/v1/devices/{$id}")->assertNoContent();
    $this->getJson('/api/v1/devices')->assertJsonCount(0, 'data');
    expect(DeviceToken::first()->revoked_at)->not->toBeNull();

    $this->postJson('/api/v1/devices', devPayload())->assertOk()->assertJsonPath('data.id', $id);
    $this->getJson('/api/v1/devices')->assertJsonCount(1, 'data');
});

test('validation, authentication, any role and the per-user device cap', function () {
    $this->postJson('/api/v1/devices', devPayload())->assertUnauthorized();
    $this->getJson('/api/v1/devices')->assertUnauthorized();

    Sanctum::actingAs(staffWithPermissions(['dashboard.view'])); // staff may register devices too
    $this->postJson('/api/v1/devices', devPayload())->assertCreated();
    $this->postJson('/api/v1/devices', [])->assertStatus(422);
    $this->postJson('/api/v1/devices', devPayload(['platform' => 'windows']))->assertStatus(422);
    $this->postJson('/api/v1/devices', devPayload(['token' => 'short']))->assertStatus(422);
    $this->postJson('/api/v1/devices', devPayload(['token' => str_repeat('x', 4097)]))->assertStatus(422);
    $this->postJson('/api/v1/devices', devPayload(['locale' => 'fr']))->assertStatus(422);

    config(['push.max_devices_per_user' => 1]);
    $this->postJson('/api/v1/devices', devPayload(['token' => 'second-token-'.str_repeat('d', 30)]))
        ->assertStatus(422)->assertJsonPath('code', 'too_many_devices');
    $this->postJson('/api/v1/devices', devPayload())->assertOk(); // re-registering the existing token still works
});

test('push driver binding: log by default, null on request', function () {
    expect(app(PushSender::class))->toBeInstanceOf(LogPushSender::class);
    config(['push.driver' => 'null']);
    expect(app(PushSender::class))->toBeInstanceOf(NullPushSender::class);
});

test('push broadcasts: skipped when disabled or without devices, sent through the PushSender otherwise', function () {
    RateLimiter::for('broadcasts', fn () => Limit::none());
    $log = new ArrayObject;
    app()->instance(PushSender::class, new class($log) implements PushSender
    {
        public function __construct(private ArrayObject $log) {}

        public function send(DeviceToken $device, string $title, string $body, array $data = []): bool
        {
            $this->log->append([$device->user_id, $title, $body]);

            return true;
        }
    });
    $sender = staffWithPermissions(['notifications.view', 'notifications.send']);
    $other = userWithRole('tenant'); // has no device
    Sanctum::actingAs($this->student);
    $this->postJson('/api/v1/devices', devPayload())->assertCreated();

    $payload = ['title' => 'Hello', 'body' => 'Hi {{name}}', 'channels' => ['push'], 'audience' => ['roles' => ['tenant']]];
    Sanctum::actingAs($sender);

    // push_enabled defaults to false → skipped
    $id = $this->postJson('/api/v1/admin/notifications/broadcasts', $payload)->assertStatus(202)->json('data.id');
    $this->getJson("/api/v1/admin/notifications/broadcasts/{$id}/deliveries?filter[status]=skipped")->assertJsonCount(2, 'data')->assertJsonPath('data.0.error', 'push_disabled');
    expect($log->getArrayCopy())->toBe([]);

    Setting::unguarded(fn () => Setting::query()->updateOrCreate(['key' => 'notification.push_enabled'], ['value' => true]));
    $id = $this->postJson('/api/v1/admin/notifications/broadcasts', $payload)->assertStatus(202)->json('data.id');
    $this->getJson("/api/v1/admin/notifications/broadcasts/{$id}/deliveries?filter[status]=sent")->assertJsonCount(1, 'data');
    $this->getJson("/api/v1/admin/notifications/broadcasts/{$id}/deliveries?filter[status]=skipped")->assertJsonCount(1, 'data')->assertJsonPath('data.0.error', 'no_device');
    $sent = $log->getArrayCopy();
    expect($sent)->toHaveCount(1)->and($sent[0][0])->toBe($this->student->id)->and($sent[0][2])->toBe('Hi '.$this->student->name);
    expect(NotificationBroadcast::count())->toBe(2);
});
