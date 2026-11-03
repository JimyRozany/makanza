<?php

use App\Models\User;
use Illuminate\Auth\Notifications\ResetPassword;
use Illuminate\Auth\Notifications\VerifyEmail;
use Illuminate\Support\Facades\Notification;

test('password reset email links to the website reset page', function () {
    Notification::fake();
    config(['app.frontend_url' => 'https://site.test']);
    $user = User::factory()->create(['email' => 'reset@example.com']);

    $this->postJson('/api/v1/forgot-password', ['email' => 'reset@example.com'])
        ->assertOk();

    Notification::assertSentTo($user, ResetPassword::class, function ($notification) use ($user) {
        $url = $notification->toMail($user)->actionUrl;

        return str_starts_with($url, 'https://site.test/reset-password?')
            && str_contains($url, 'token=')
            && str_contains($url, urlencode('reset@example.com'));
    });
});

test('forgot password returns 200 for unknown emails without sending anything', function () {
    Notification::fake();

    $this->postJson('/api/v1/forgot-password', ['email' => 'nobody@example.com'])
        ->assertOk();

    Notification::assertNothingSent();
});

test('verification email links to the website and the forwarded parts validate against the API', function () {
    Notification::fake();
    config(['app.frontend_url' => 'https://site.test']);
    $user = User::factory()->unverified()->create();

    $notification = new VerifyEmail;
    $url = $notification->toMail($user)->actionUrl;

    expect($url)->toStartWith('https://site.test/verify-email?');
    parse_str((string) parse_url($url, PHP_URL_QUERY), $q);
    expect($q)->toHaveKeys(['id', 'hash', 'expires', 'signature']);

    $this->getJson("/api/v1/email/verify/{$q['id']}/{$q['hash']}?expires={$q['expires']}&signature={$q['signature']}")
        ->assertOk();

    expect($user->fresh()->hasVerifiedEmail())->toBeTrue();
});
