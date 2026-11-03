<?php

use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;

test('not found API route returns formatted error with request_id', function () {
    $response = $this->getJson('/api/v1/non-existent-route-404');

    $response->assertStatus(404)
        ->assertJsonStructure([
            'message',
            'code',
            'request_id',
        ])
        ->assertJson([
            'code' => 'not_found',
        ]);

    $requestId = $response->json('request_id');
    expect($requestId)->not->toBeEmpty()
        ->and($response->headers->get('X-Request-Id'))->toBe($requestId);
});

test('validation error returns code validation_failed with errors dictionary and request_id', function () {
    Route::post('/api/v1/test-validation', function (Request $request) {
        $request->validate([
            'title' => 'required|string',
            'amount' => 'required|numeric',
        ]);

        return response()->json(['data' => 'ok']);
    });

    $response = $this->postJson('/api/v1/test-validation', [
        'title' => '',
    ]);

    $response->assertStatus(422)
        ->assertJsonStructure([
            'message',
            'code',
            'errors' => ['title', 'amount'],
            'request_id',
        ])
        ->assertJson([
            'code' => 'validation_failed',
        ]);

    $requestId = $response->json('request_id');
    expect($requestId)->not->toBeEmpty()
        ->and($response->headers->get('X-Request-Id'))->toBe($requestId);
});
