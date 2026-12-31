<?php

use App\Models\User;

/*
 * Launch preparation 2026-12-31: validation messages follow Accept-Language (lang/ar/*.php, lang/ar.json).
 */

test('an Arabic request gets Arabic rule messages with Arabic field names and summary', function () {
    $response = $this->postJson('/api/v1/contact-messages', ['email' => 'not-an-email'], ['Accept-Language' => 'ar']);

    $response->assertUnprocessable()
        ->assertJsonPath('code', 'validation_failed')
        ->assertJsonPath('errors.name.0', 'خانة الاسم مطلوبة.')
        ->assertJsonPath('errors.email.0', 'اكتب إيميل صحيح في خانة الإيميل.')
        ->assertJsonPath('errors.message.0', 'خانة الرسالة مطلوبة.')
        ->assertJsonPath('message', 'خانة الاسم مطلوبة. (وكمان 2 أخطاء تانية)');
});

test('an Arabic request names nested fields in Arabic', function () {
    $response = $this->getJson('/api/v1/listings?filter[min_price]=abc', ['Accept-Language' => 'ar']);

    $response->assertUnprocessable()
        ->assertJsonPath('errors', ['filter.min_price' => ['قيمة أقل سعر لازم تكون رقم.']]);
});

test('an Arabic request gets the Arabic text of a custom message', function () {
    $user = User::factory()->create();

    $response = $this->postJson('/api/v1/login', ['email' => $user->email, 'password' => 'wrong-password'], ['Accept-Language' => 'ar']);

    $response->assertUnprocessable()
        ->assertJsonPath('errors.email.0', 'الإيميل أو كلمة السر غلط.');
});

test('an English request keeps the English messages', function () {
    $response = $this->postJson('/api/v1/contact-messages', ['email' => 'not-an-email'], ['Accept-Language' => 'en']);

    $response->assertUnprocessable()
        ->assertJsonPath('errors.name.0', 'The name field is required.')
        ->assertJsonPath('message', 'The name field is required. (and 2 more errors)');
});
