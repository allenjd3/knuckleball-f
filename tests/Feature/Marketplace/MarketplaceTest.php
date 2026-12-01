<?php

use App\Enums\OfferStatus;
use App\Enums\OfferType;
use App\Exceptions\MarketplaceException;
use App\Jobs\SendExpoPushJob;
use App\Livewire\MessagesInbox;
use App\Livewire\ShowConversation;
use App\Livewire\ShowPlayer;
use App\Livewire\UserProfile;
use App\Models\Conversation;
use App\Models\Player;
use App\Models\User;
use App\Models\UserCard;
use App\Notifications\MarketplaceMessageReceived;
use App\Notifications\MarketplaceOfferUpdated;
use App\Services\MarketplaceService;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Queue;
use Laravel\Sanctum\Sanctum;
use Livewire\Livewire;

function listedCard(array $attributes = []): UserCard
{
    $seller = User::factory()->create(['pro_expires_at' => now()->addMonth()]);

    return UserCard::factory()->for($seller)->forSale(20)->create($attributes);
}

function marketplace(): MarketplaceService
{
    return app(MarketplaceService::class);
}

test('a buyer can open one conversation per listed card', function () {
    $card = listedCard();
    $buyer = User::factory()->create();

    $first = marketplace()->conversationAbout($buyer, $card);
    $again = marketplace()->conversationAbout($buyer, $card);

    expect($again->id)->toBe($first->id)
        ->and($first->participants->pluck('id')->sort()->values()->all())->toBe(collect([$buyer->id, $card->user_id])->sort()->values()->all());
});

test('members cannot message about their own or unlisted cards, or message themselves', function () {
    $card = listedCard();
    $unlisted = UserCard::factory()->create();

    expect(fn () => marketplace()->conversationAbout($card->user, $card))->toThrow(MarketplaceException::class, 'your own card')
        ->and(fn () => marketplace()->conversationAbout(User::factory()->create(), $unlisted))->toThrow(MarketplaceException::class, 'no longer listed')
        ->and(fn () => marketplace()->conversationWith($card->user, $card->user))->toThrow(MarketplaceException::class, "can't message yourself");
});

test('sending a message notifies the other member and tracks unread', function () {
    Notification::fake();
    Queue::fake();
    $card = listedCard();
    $card->user->update(['expo_push_token' => 'ExponentPushToken[seller]']);
    $buyer = User::factory()->create();
    $conversation = marketplace()->conversationAbout($buyer, $card);

    marketplace()->sendMessage($conversation, $buyer, 'Is this still available?');

    Notification::assertSentTo($card->user, MarketplaceMessageReceived::class);
    Notification::assertNotSentTo($buyer, MarketplaceMessageReceived::class);
    Queue::assertPushed(SendExpoPushJob::class, fn ($job) => $job->tokens === ['ExponentPushToken[seller]'] && $job->body === 'Is this still available?');

    $conversation->load('participants');
    expect($conversation->unreadCountFor($card->user))->toBe(1)
        ->and($conversation->unreadCountFor($buyer))->toBe(0)
        ->and($card->user->unreadConversationsCount())->toBe(1);

    $conversation->markReadFor($card->user);
    expect($card->user->unreadConversationsCount())->toBe(0);
});

test('outsiders cannot post in a conversation', function () {
    $conversation = marketplace()->conversationAbout(User::factory()->create(), listedCard());

    expect(fn () => marketplace()->sendMessage($conversation, User::factory()->create(), 'hi'))
        ->toThrow(MarketplaceException::class, 'not part of this conversation');
});

test('the full offer lifecycle: offer, accept, ship', function () {
    Notification::fake();
    $card = listedCard();
    $buyer = User::factory()->create();
    $conversation = marketplace()->conversationAbout($buyer, $card);

    $offer = marketplace()->makeOffer($conversation, $buyer, OfferType::Cash, 15.5, 'Can pay today');
    expect($offer->status)->toBe(OfferStatus::Pending)->and($offer->to_user_id)->toBe($card->user_id);
    Notification::assertSentTo($card->user, MarketplaceOfferUpdated::class);

    expect(fn () => marketplace()->accept($offer, $buyer))->toThrow(MarketplaceException::class, 'Only the card owner');

    marketplace()->accept($offer, $card->user);
    expect($offer->fresh()->status)->toBe(OfferStatus::Accepted)
        ->and($card->fresh()->is_for_sale_or_trade)->toBeFalse();
    Notification::assertSentTo($buyer, MarketplaceOfferUpdated::class);

    marketplace()->complete($offer, $card->user);
    expect($offer->fresh()->status)->toBe(OfferStatus::Completed)->and($offer->fresh()->completed_at)->not->toBeNull();
});

test('accepting one offer declines the other pending offers on that card', function () {
    $card = listedCard();
    $buyerA = User::factory()->create();
    $buyerB = User::factory()->create();
    $offerA = marketplace()->makeOffer(marketplace()->conversationAbout($buyerA, $card), $buyerA, OfferType::Cash, 10, null);
    $offerB = marketplace()->makeOffer(marketplace()->conversationAbout($buyerB, $card), $buyerB, OfferType::Trade, null, 'My Ripken rookie');

    marketplace()->accept($offerB, $card->user);

    expect($offerA->fresh()->status)->toBe(OfferStatus::Declined)
        ->and($offerB->fresh()->status)->toBe(OfferStatus::Accepted);
});

test('a new offer replaces the buyer\'s earlier pending offer', function () {
    $card = listedCard();
    $buyer = User::factory()->create();
    $conversation = marketplace()->conversationAbout($buyer, $card);

    $first = marketplace()->makeOffer($conversation, $buyer, OfferType::Cash, 10, null);
    marketplace()->makeOffer($conversation, $buyer, OfferType::Cash, 12, null);

    expect($first->fresh()->status)->toBe(OfferStatus::Withdrawn);
});

test('offers are validated', function () {
    $card = listedCard();
    $buyer = User::factory()->create();
    $conversation = marketplace()->conversationAbout($buyer, $card);

    expect(fn () => marketplace()->makeOffer($conversation, $buyer, OfferType::Cash, 0, null))->toThrow(MarketplaceException::class, 'Enter the amount')
        ->and(fn () => marketplace()->makeOffer($conversation, $buyer, OfferType::Trade, null, ' '))->toThrow(MarketplaceException::class, 'Describe what you would trade')
        ->and(fn () => marketplace()->makeOffer($conversation, $card->user, OfferType::Cash, 5, null))->toThrow(MarketplaceException::class, 'your own card');

    $direct = marketplace()->conversationWith($buyer, $card->user);
    expect(fn () => marketplace()->makeOffer($direct, $buyer, OfferType::Cash, 5, null))->toThrow(MarketplaceException::class, 'only be made on a listed card');
});

test('declined offers cannot be accepted later', function () {
    $card = listedCard();
    $buyer = User::factory()->create();
    $offer = marketplace()->makeOffer(marketplace()->conversationAbout($buyer, $card), $buyer, OfferType::Cash, 10, null);

    marketplace()->decline($offer, $card->user);

    expect(fn () => marketplace()->accept($offer->fresh(), $card->user))->toThrow(MarketplaceException::class, 'already Declined');
});

test('message buttons on player pages and profiles open conversations', function () {
    $player = Player::factory()->published()->create();
    $card = listedCard(['player_id' => $player->id]);
    $buyer = User::factory()->create();

    Livewire::actingAs($buyer)->test(ShowPlayer::class, ['player' => $player])
        ->call('messageSeller', $card->id)
        ->assertRedirect(Conversation::sole()->path());

    Livewire::actingAs($buyer)->test(UserProfile::class, ['user' => $card->user->slug])
        ->assertSee('Message')
        ->call('messageMember')
        ->assertRedirect();

    expect(Conversation::count())->toBe(2);
});

test('the conversation page lets members chat, offer and respond', function () {
    Notification::fake();
    $card = listedCard();
    $buyer = User::factory()->create();
    $conversation = marketplace()->conversationAbout($buyer, $card);

    Livewire::actingAs($buyer)->test(ShowConversation::class, ['conversation' => $conversation])
        ->assertSee('Make an offer')
        ->set('body', 'Would you take $15?')
        ->call('send')
        ->assertSet('body', '')
        ->assertSee('Would you take $15?')
        ->set('offerType', 'cash')
        ->set('offerAmount', '')
        ->call('makeOffer')
        ->assertHasErrors(['offerAmount' => 'required_if'])
        ->set('offerAmount', '15')
        ->call('makeOffer')
        ->assertSee('$15.00')
        ->assertSee('Withdraw');

    $offer = $conversation->offers()->sole();

    Livewire::actingAs($card->user)->test(ShowConversation::class, ['conversation' => $conversation])
        ->assertDontSee('Make an offer')
        ->assertSee('Accept')
        ->call('respond', $offer->id, 'accept')
        ->assertSee('Mark as shipped')
        ->call('respond', $offer->id, 'complete')
        ->assertSee('Completed');
});

test('members cannot open other people\'s conversations', function () {
    $conversation = marketplace()->conversationAbout(User::factory()->create(), listedCard());

    Livewire::actingAs(User::factory()->create())
        ->test(ShowConversation::class, ['conversation' => $conversation])
        ->assertForbidden();

    $this->actingAs(User::factory()->create())->get(route('messages.show', $conversation))->assertForbidden();
});

test('the inbox lists conversations with unread counts', function () {
    $card = listedCard();
    $buyer = User::factory()->create(['name' => 'Buyer Bob']);
    $conversation = marketplace()->conversationAbout($buyer, $card);
    marketplace()->sendMessage($conversation, $buyer, 'Still have it?');

    Livewire::actingAs($card->user)->test(MessagesInbox::class)
        ->assertSee('Buyer Bob')
        ->assertSee('Still have it?');

    $this->actingAs($card->user)->get(route('messages.index'))->assertOk();
    $this->get(route('messages.index'))->assertOk();
});

test('the messages api supports the whole flow', function () {
    Notification::fake();
    $card = listedCard();
    $buyer = User::factory()->create();

    Sanctum::actingAs($buyer);
    $conversationId = $this->postJson(route('api.v1.conversations.store'), ['user_card_id' => $card->id])
        ->assertCreated()
        ->assertJsonPath('data.other.id', $card->user_id)
        ->assertJsonPath('data.i_own_card', false)
        ->json('data.id');

    $this->postJson(route('api.v1.conversations.messages.store', $conversationId), ['body' => 'Hi!'])
        ->assertCreated()->assertJsonPath('data.is_mine', true);

    $offerId = $this->postJson(route('api.v1.conversations.offers.store', $conversationId), ['type' => 'cash', 'amount' => 18])
        ->assertCreated()->assertJsonPath('data.status', 'pending')->json('data.id');

    $this->postJson(route('api.v1.conversations.offers.store', $conversationId), ['type' => 'trade'])
        ->assertJsonValidationErrors(['trade_note']);

    Sanctum::actingAs($card->user);
    $this->getJson(route('api.v1.conversations.index'))
        ->assertJsonPath('data.0.unread_count', 1)
        ->assertJsonPath('meta.unread_conversations', 1);

    $this->getJson(route('api.v1.conversations.show', $conversationId))
        ->assertJsonCount(1, 'data.messages')
        ->assertJsonPath('data.offers.0.to_me', true);

    $this->postJson(route('api.v1.offers.respond', [$offerId, 'accept']))->assertSuccessful()->assertJsonPath('data.status', 'accepted');

    Sanctum::actingAs(User::factory()->create());
    $this->getJson(route('api.v1.conversations.show', $conversationId))->assertForbidden();
    $this->postJson(route('api.v1.offers.respond', [$offerId, 'complete']))->assertForbidden();
});

test('the api rejects conversations about your own card', function () {
    $card = listedCard();
    Sanctum::actingAs($card->user);

    $this->postJson(route('api.v1.conversations.store'), ['user_card_id' => $card->id])
        ->assertUnprocessable()
        ->assertJsonPath('message', "That's your own card.");
});
