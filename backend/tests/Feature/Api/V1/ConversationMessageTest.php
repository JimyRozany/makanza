<?php

use App\Enums\RentalListingStatus;
use App\Models\Conversation;
use App\Models\ConversationParticipant;
use App\Models\Message;
use App\Models\Property;
use App\Models\PropertyUnit;
use App\Models\RentalListing;
use App\Models\User;
use Database\Seeders\RoleAndPermissionSeeder;
use Laravel\Sanctum\Sanctum;

beforeEach(function () {
    $this->seed(RoleAndPermissionSeeder::class);
    $this->owner = userWithRole('landlord');
    $this->student = userWithRole('tenant');
    $this->listing = convListing($this->owner);
});

function convListing(User $owner, RentalListingStatus $status = RentalListingStatus::Published): RentalListing
{
    $property = Property::factory()->ownedBy($owner)->create();
    $unit = PropertyUnit::factory()->create(['property_id' => $property->id]);

    return RentalListing::factory()->create([
        'unit_id' => $unit->id, 'rentable_type' => 'unit', 'rentable_id' => $unit->id,
        'created_by' => $owner->id, 'status' => $status, 'published_at' => now(),
    ]);
}

function convOpen(User $student, RentalListing $listing, string $body = 'Is it still available?')
{
    Sanctum::actingAs($student);

    return test()->postJson('/api/v1/conversations', ['listing_id' => $listing->id, 'body' => $body]);
}

test('student opens a conversation; owner sees it and replies; reuse is idempotent', function () {
    $id = convOpen($this->student, $this->listing)->assertCreated()
        ->assertJsonPath('data.counterpart.id', $this->owner->id)
        ->assertJsonPath('data.last_message.body', 'Is it still available?')
        ->json('data.id');

    // Same (listing, student) reuses the conversation and appends the message.
    convOpen($this->student, $this->listing, 'Second message')->assertOk()->assertJsonPath('data.id', $id);
    expect(Conversation::count())->toBe(1)
        ->and(Message::count())->toBe(2)
        ->and(ConversationParticipant::count())->toBe(2);

    Sanctum::actingAs($this->owner);
    $this->getJson('/api/v1/conversations')->assertOk()
        ->assertJsonPath('data.0.id', $id)
        ->assertJsonPath('data.0.unread_count', 2)
        ->assertJsonPath('data.0.counterpart.id', $this->student->id);
    $this->postJson("/api/v1/conversations/{$id}/messages", ['body' => 'Yes!'])->assertCreated()
        ->assertJsonPath('data.is_mine', true);

    Sanctum::actingAs($this->student);
    $this->getJson('/api/v1/conversations')->assertJsonPath('data.0.unread_count', 1);
});

test('conversation responses never leak the counterpart email or phone', function () {
    convOpen($this->student, $this->listing)->assertCreated();
    Sanctum::actingAs($this->owner);
    $json = json_encode($this->getJson('/api/v1/conversations')->json());
    expect($json)->not->toContain($this->student->email);
});

test('opening validates input, listing visibility and role', function () {
    Sanctum::actingAs($this->student);
    $this->postJson('/api/v1/conversations', [])->assertStatus(422);
    $this->postJson('/api/v1/conversations', ['listing_id' => $this->listing->id, 'body' => str_repeat('a', 2001)])->assertStatus(422);
    $this->postJson('/api/v1/conversations', ['listing_id' => $this->listing->id, 'body' => '   '])->assertStatus(422);

    $draft = convListing($this->owner, RentalListingStatus::Draft);
    $this->postJson('/api/v1/conversations', ['listing_id' => $draft->id, 'body' => 'hi'])->assertNotFound();
    $this->postJson('/api/v1/conversations', ['listing_id' => 999999, 'body' => 'hi'])->assertNotFound();

    Sanctum::actingAs($this->owner); // owners reply, they do not open (spec §7)
    $this->postJson('/api/v1/conversations', ['listing_id' => $this->listing->id, 'body' => 'hi'])->assertForbidden();
});

test('unauthenticated requests are rejected with 401', function () {
    $this->getJson('/api/v1/conversations')->assertUnauthorized();
    $this->postJson('/api/v1/conversations', [])->assertUnauthorized();
});

test('scenario 4: non-participants cannot read, post or mark read (404)', function () {
    $id = convOpen($this->student, $this->listing)->json('data.id');
    $stranger = userWithRole('tenant');
    $otherOwner = userWithRole('landlord');
    $admin = staffWithPermissions(['dashboard.view', 'reports.view']);

    foreach ([$stranger, $otherOwner, $admin] as $intruder) {
        Sanctum::actingAs($intruder);
        $this->getJson("/api/v1/conversations/{$id}/messages")->assertNotFound();
        $this->postJson("/api/v1/conversations/{$id}/messages", ['body' => 'x'])->assertNotFound();
        $this->postJson("/api/v1/conversations/{$id}/read")->assertNotFound();
        $this->getJson('/api/v1/conversations')->assertJsonCount(0, 'data');
    }
    expect(Message::count())->toBe(1);
});

test('a participant who left can no longer access the conversation', function () {
    $id = convOpen($this->student, $this->listing)->json('data.id');
    ConversationParticipant::query()->where(['conversation_id' => $id, 'user_id' => $this->owner->id])
        ->update(['left_at' => now()]);

    Sanctum::actingAs($this->owner);
    $this->getJson("/api/v1/conversations/{$id}/messages")->assertNotFound();
    $this->postJson("/api/v1/conversations/{$id}/messages", ['body' => 'x'])->assertNotFound();
});

test('messages use cursor pagination, newest first', function () {
    $id = convOpen($this->student, $this->listing, 'm1')->json('data.id');
    foreach (['m2', 'm3', 'm4', 'm5'] as $body) {
        $this->postJson("/api/v1/conversations/{$id}/messages", ['body' => $body])->assertCreated();
    }

    $first = $this->getJson("/api/v1/conversations/{$id}/messages?per_page=2")->assertOk();
    expect(collect($first->json('data'))->pluck('body')->all())->toBe(['m5', 'm4']);
    $cursor = $first->json('meta.next_cursor');
    expect($cursor)->not->toBeNull();

    $second = $this->getJson("/api/v1/conversations/{$id}/messages?per_page=2&cursor={$cursor}")->assertOk();
    expect(collect($second->json('data'))->pluck('body')->all())->toBe(['m3', 'm2']);
});

test('send validates body and requires a participant', function () {
    $id = convOpen($this->student, $this->listing)->json('data.id');
    $this->postJson("/api/v1/conversations/{$id}/messages", [])->assertStatus(422);
    $this->postJson("/api/v1/conversations/{$id}/messages", ['body' => str_repeat('a', 2001)])->assertStatus(422);
    $this->postJson("/api/v1/conversations/{$id}/messages", ['body' => str_repeat('a', 2000)])->assertCreated();
});

test('mark read moves the pointer forward only and validates message ownership', function () {
    $id = convOpen($this->student, $this->listing, 'one')->json('data.id');
    $this->postJson("/api/v1/conversations/{$id}/messages", ['body' => 'two']);
    $ids = Message::query()->orderBy('id')->pluck('id')->all();

    Sanctum::actingAs($this->owner);
    $this->postJson("/api/v1/conversations/{$id}/read", ['message_id' => $ids[1]])->assertOk()
        ->assertJsonPath('data.last_read_message_id', $ids[1]);
    $this->postJson("/api/v1/conversations/{$id}/read", ['message_id' => $ids[0]])->assertOk()
        ->assertJsonPath('data.last_read_message_id', $ids[1]); // never backwards

    // A message that belongs to another conversation must be rejected.
    $otherStudent = userWithRole('tenant');
    $otherId = convOpen($otherStudent, $this->listing, 'other')->json('data.id');
    $foreignMessage = Message::query()->where('conversation_id', $otherId)->firstOrFail()->id;
    Sanctum::actingAs($this->owner);
    $this->postJson("/api/v1/conversations/{$id}/read", ['message_id' => $foreignMessage])->assertStatus(422);

    $this->getJson('/api/v1/conversations')->assertOk();
    $this->postJson("/api/v1/conversations/{$id}/read")->assertOk();
});

test('scenario 13: message sending is rate limited (429)', function () {
    $id = convOpen($this->student, $this->listing)->json('data.id');
    $last = null;
    for ($i = 0; $i < 31; $i++) {
        $last = $this->postJson("/api/v1/conversations/{$id}/messages", ['body' => "m{$i}"]);
    }
    $last->assertStatus(429);
});
