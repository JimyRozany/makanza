<?php

namespace App\Services;

use App\Enums\RentalListingStatus;
use App\Exceptions\ApiException;
use App\Models\Conversation;
use App\Models\ConversationParticipant;
use App\Models\Message;
use App\Models\RentalListing;
use App\Models\User;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;

/** Phase 6.1: listing conversations between one student and the listing's owner. */
class ConversationService
{
    /**
     * Student opens (or reuses) the conversation for (listing, student) and posts the first message.
     *
     * @return array{0: Conversation, 1: bool} the conversation and whether it was newly created
     */
    public function open(User $student, int $listingId, string $body): array
    {
        // Only publicly visible listings can be contacted; anything else is 404 (no existence leak).
        $listing = RentalListing::query()->with('unit.property')
            ->where('status', RentalListingStatus::Published)->find($listingId);
        $ownerId = $listing?->unit?->property?->landlord_id;
        if ($listing === null || $ownerId === null) {
            throw new ApiException('not_found', 'Listing not found.', 404);
        }
        if ($ownerId === $student->id) {
            throw new ApiException('validation_failed', 'You cannot message yourself.', 422);
        }

        return DB::transaction(function () use ($student, $listing, $ownerId, $body): array {
            $created = false;
            $conversation = Conversation::query()
                ->where(['rental_listing_id' => $listing->id, 'tenant_id' => $student->id])->first();

            if ($conversation === null) {
                try {
                    $conversation = Conversation::query()->create([
                        'rental_listing_id' => $listing->id, 'tenant_id' => $student->id,
                    ]);
                    $created = true;
                } catch (UniqueConstraintViolationException) {
                    $conversation = Conversation::query()
                        ->where(['rental_listing_id' => $listing->id, 'tenant_id' => $student->id])->firstOrFail();
                }
            }

            foreach ([$student->id, $ownerId] as $userId) {
                ConversationParticipant::query()->firstOrCreate(
                    ['conversation_id' => $conversation->id, 'user_id' => $userId],
                    ['joined_at' => now()],
                );
            }

            $this->post($conversation, $student, $body);

            return [$conversation, $created];
        });
    }

    /** Appends a message; the sender must be a current participant (checked under a row lock). */
    public function send(Conversation $conversation, User $sender, string $body): Message
    {
        return DB::transaction(function () use ($conversation, $sender, $body): Message {
            Conversation::query()->whereKey($conversation->id)->lockForUpdate()->firstOrFail();

            return $this->post($conversation, $sender, $body);
        });
    }

    /**
     * Marks the conversation read up to $messageId (default: latest). The pointer never moves backwards.
     */
    public function markRead(Conversation $conversation, User $user, ?int $messageId = null): ConversationParticipant
    {
        return DB::transaction(function () use ($conversation, $user, $messageId): ConversationParticipant {
            $latest = (int) Message::query()->where('conversation_id', $conversation->id)->max('id');
            if ($messageId !== null && ! Message::query()
                ->where('conversation_id', $conversation->id)->whereKey($messageId)->exists()) {
                throw new ApiException('validation_failed', 'The given message does not belong to this conversation.', 422, [
                    'message_id' => ['The selected message id is invalid.'],
                ]);
            }
            $target = $messageId ?? $latest;

            $participant = ConversationParticipant::query()
                ->where(['conversation_id' => $conversation->id, 'user_id' => $user->id])
                ->whereNull('left_at')->lockForUpdate()->firstOrFail();

            if ($target > (int) $participant->last_read_message_id) {
                $participant->forceFill(['last_read_message_id' => $target])->save();
            }

            return $participant->refresh();
        });
    }

    /**
     * Unread message counts (messages from others after the user's read pointer) per conversation id.
     *
     * @param  array<int, int>  $conversationIds
     * @return array<int, int>
     */
    public function unreadCounts(User $user, array $conversationIds): array
    {
        if ($conversationIds === []) {
            return [];
        }

        return Message::query()
            ->join('conversation_participants as cp', function ($join) use ($user): void {
                $join->on('cp.conversation_id', '=', 'messages.conversation_id')->where('cp.user_id', '=', $user->id);
            })
            ->whereIn('messages.conversation_id', $conversationIds)
            ->where('messages.sender_id', '!=', $user->id)
            ->whereRaw('messages.id > COALESCE(cp.last_read_message_id, 0)')
            ->whereNull('messages.deleted_at')
            ->groupBy('messages.conversation_id')
            ->selectRaw('messages.conversation_id as cid, COUNT(*) as total')
            ->pluck('total', 'cid')
            ->map(fn ($n) => (int) $n)->all();
    }

    private function post(Conversation $conversation, User $sender, string $body): Message
    {
        $isParticipant = ConversationParticipant::query()
            ->where(['conversation_id' => $conversation->id, 'user_id' => $sender->id])
            ->whereNull('left_at')->exists();
        if (! $isParticipant) {
            throw new ApiException('not_found', 'Conversation not found.', 404);
        }

        $message = Message::query()->create([
            'conversation_id' => $conversation->id, 'sender_id' => $sender->id, 'body' => $body,
        ]);
        $conversation->forceFill(['last_message_at' => $message->created_at])->save();

        // Sending implies the sender has read everything up to their own message.
        ConversationParticipant::query()
            ->where(['conversation_id' => $conversation->id, 'user_id' => $sender->id])
            ->update(['last_read_message_id' => $message->id]);

        return $message;
    }
}
