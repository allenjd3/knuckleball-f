<?php

namespace App\Http\Controllers\Api\V1;

use App\Enums\OfferType;
use App\Exceptions\MarketplaceException;
use App\Http\Controllers\Controller;
use App\Http\Requests\Api\V1\MakeOfferRequest;
use App\Http\Requests\Api\V1\SendMessageRequest;
use App\Http\Requests\Api\V1\StartConversationRequest;
use App\Http\Resources\V1\ConversationResource;
use App\Http\Resources\V1\MessageResource;
use App\Http\Resources\V1\OfferResource;
use App\Models\Conversation;
use App\Models\Offer;
use App\Models\User;
use App\Models\UserCard;
use App\Services\MarketplaceService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Support\Facades\Gate;

class ConversationController extends Controller
{
    public function __construct(private MarketplaceService $marketplace) {}

    public function index(Request $request): AnonymousResourceCollection
    {
        $conversations = Conversation::query()
            ->forUser($request->user())
            ->started()
            ->with(['participants', 'latestMessage.user', 'userCard.player.media', 'userCard.cardSet'])
            ->orderByDesc('last_message_at')
            ->orderByDesc('id')
            ->paginate(30);

        return ConversationResource::collection($conversations)->additional([
            'meta' => ['unread_conversations' => $request->user()->unreadConversationsCount()],
        ]);
    }

    public function store(StartConversationRequest $request): JsonResponse
    {
        $user = $request->user();

        $conversation = $request->filled('user_card_id')
            ? $this->marketplace->conversationAbout($user, UserCard::findOrFail($request->integer('user_card_id')))
            : $this->marketplace->conversationWith($user, User::findOrFail($request->integer('user_id')));

        return ConversationResource::make($conversation->load(['participants', 'latestMessage.user', 'userCard.player.media', 'userCard.cardSet']))
            ->response()
            ->setStatusCode($conversation->wasRecentlyCreated ? 201 : 200);
    }

    public function show(Request $request, Conversation $conversation): JsonResponse
    {
        Gate::authorize('view', $conversation);

        $conversation->markReadFor($request->user());
        $conversation->load(['participants', 'latestMessage.user', 'userCard.player.media', 'userCard.cardSet']);

        return response()->json([
            'data' => [
                ...ConversationResource::make($conversation)->resolve($request),
                'messages' => MessageResource::collection($conversation->messages()->with('user')->oldest()->get())->resolve($request),
                'offers' => OfferResource::collection($conversation->offers()->with(['fromUser', 'reviews'])->oldest()->get())->resolve($request),
            ],
        ]);
    }

    public function sendMessage(SendMessageRequest $request, Conversation $conversation): JsonResponse
    {
        $message = $this->marketplace->sendMessage($conversation, $request->user(), $request->string('body'));

        return MessageResource::make($message->load('user'))->response()->setStatusCode(201);
    }

    public function makeOffer(MakeOfferRequest $request, Conversation $conversation): JsonResponse
    {
        $offer = $this->marketplace->makeOffer(
            $conversation,
            $request->user(),
            OfferType::from($request->input('type')),
            $request->filled('amount') ? (float) $request->input('amount') : null,
            $request->input('trade_note'),
        );

        return OfferResource::make($offer->load('fromUser'))->response()->setStatusCode(201);
    }

    public function review(Request $request, Offer $offer): JsonResponse
    {
        Gate::authorize('view', $offer->conversation);

        $data = $request->validate([
            'rating' => ['required', 'integer', 'between:1,5'],
            'comment' => ['nullable', 'string', 'max:500'],
        ], ['rating.required' => 'Choose a rating from 1 to 5.']);

        $review = $this->marketplace->review($offer, $request->user(), (int) $data['rating'], $data['comment'] ?? null);

        return response()->json(['data' => ['id' => $review->id, 'rating' => $review->rating, 'comment' => $review->comment]], 201);
    }

    public function respond(Request $request, Offer $offer, string $action): OfferResource
    {
        Gate::authorize('view', $offer->conversation);

        $user = $request->user();

        $offer = match ($action) {
            'accept' => $this->marketplace->accept($offer, $user),
            'decline' => $this->marketplace->decline($offer, $user),
            'withdraw' => $this->marketplace->withdraw($offer, $user),
            'complete' => $this->marketplace->complete($offer, $user),
            default => throw new MarketplaceException('Unknown action.'),
        };

        return OfferResource::make($offer->load('fromUser'));
    }
}
