<?php

test('health endpoint returns ok and database connectivity', function () {
    $response = $this->getJson('/api/v1/health');

    $response->assertStatus(200)
        ->assertJsonStructure([
            'status',
            'timestamp',
            'services' => [
                'database',
            ],
        ])
        ->assertJson([
            'status' => 'ok',
            'services' => [
                'database' => 'connected',
            ],
        ]);

    expect($response->headers->get('X-Request-Id'))->not->toBeNull();
});

test('health endpoint propagates custom X-Request-Id header', function () {
    $customId = 'test-request-id-12345';

    $response = $this->withHeaders([
        'X-Request-Id' => $customId,
    ])->getJson('/api/v1/health');

    $response->assertStatus(200);
    expect($response->headers->get('X-Request-Id'))->toBe($customId);
});
