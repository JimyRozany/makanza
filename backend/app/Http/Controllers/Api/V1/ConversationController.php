<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Requests\Tenant\StoreConversationRequest;
use App\Http\Requests\Tenant\StoreMessageRequest;
use App\Http\Resources\ConversationResource;
use App\Http\Resources\MessageResource;
use App\Models\Conversation;
use App\Services\ConversationService;
use App\Support\AdvertiserGate;
use App\Support\ApiResponse;
use App\Support\IdentityVerification;
use Illuminate\Foundation\Auth\Access\AuthorizesRequests;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/** Phase 6.1 — shared authenticated endpoints (API_SPECIFICATION §7); participants only (others get 404). */
class ConversationController extends Controller
{
    use AuthorizesRequests;

    public function __construct(private ConversationService $conversations) {}

    public function index(Request $request): JsonResponse
    {
        $user = $request->user();
        $page = Conversation::query()
            ->whereHas('participants', fn ($q) => $q->where('user_id', $user->id)->whereNull('left_at'))
            ->with(['listing:id,title,slug', 'participants.user:id,name', 'latestMessage'])
            ->orderByDesc('last_message_at')->orderByDesc('id')
            ->paginate(ApiResponse::perPage($request));

        $unread = $this->conversations->unreadCounts($user, $page->getCollection()->pluck('id')->all());
        $page->getCollection()->each(fn (Conversation $c) => $c->setAttribute('unread_count', $unread[$c->id] ?? 0));

        return ApiResponse::paginated($page, ConversationResource::class, $request);
    }

    public function store(StoreConversationRequest $request): JsonResponse
    {
        [$conversation, $created] = $this->conversations->open(
            $request->user(), (int) $request->validated('listing_id'), $request->validated('body'),
        );
        $conversation->load(['listing:id,title,slug', 'participants.user:id,name', 'latestMessage']);
        $conversation->setAttribute('unread_count', 0);

        return (new ConversationResource($conversation))->response()->setStatusCode($created ? 201 : 200);
    }

    public function messages(Request $request, Conversation $myConversation): JsonResponse
    {
        $this->authorize('view', $myConversation);

        $page = $myConversation->messages()->orderByDesc('id')
            ->cursorPaginate(ApiResponse::perPage($request, 30));

        return response()->json([
            'data' => MessageResource::collection($page->getCollection())->resolve($request),
            'meta' => [
                'per_page' => $page->perPage(),
                'next_cursor' => $page->nextCursor()?->encode(),
                'prev_cursor' => $page->previousCursor()?->encode(),
            ],
        ]);
    }

    public function send(StoreMessageRequest $request, Conversation $myConversation): JsonResponse
    {
        $this->authorize('send', $myConversation);
        // Stage R D106: the advertiser side of a conversation must be identity-verified to reply;
        // D116: so must the seeker side to write to the owner.
        if ($request->user()->id !== $myConversation->tenant_id) {
            AdvertiserGate::assertVerified($request->user());
        } else {
            IdentityVerification::assertSeekerVerified($request->user());
        }

        $message = $this->conversations->send($myConversation, $request->user(), $request->validated('body'));

        return (new MessageResource($message))->response()->setStatusCode(201);
    }

    public function read(Request $request, Conversation $myConversation): JsonResponse
    {
        $this->authorize('markRead', $myConversation);
        $data = $request->validate(['message_id' => ['sometimes', 'nullable', 'integer', 'min:1']]);

        $participant = $this->conversations->markRead($myConversation, $request->user(), $data['message_id'] ?? null);

        return response()->json(['data' => [
            'conversation_id' => $myConversation->id,
            'last_read_message_id' => $participant->last_read_message_id,
        ]]);
    }
}
