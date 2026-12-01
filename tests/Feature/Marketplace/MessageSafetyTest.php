<?php

use App\Enums\MessagePrivacy;
use App\Enums\MessageReportReason;
use App\Enums\OfferStatus;
use App\Enums\OfferType;
use App\Enums\Role;
use App\Exceptions\MarketplaceException;
use App\Filament\Resources\MessageReportResource\Pages\ListMessageReports;
use App\Livewire\MessagesInbox;
use App\Livewire\ShowConversation;
use App\Livewire\UserProfile;
use App\Models\Conversation;
use App\Models\Message;
use App\Models\MessageReport;
use App\Models\User;
use App\Models\UserCard;
use App\Services\MarketplaceService;
use App\Services\MessageSafetyService;
use Filament\Facades\Filament;
use Laravel\Sanctum\Sanctum;
use Livewire\Livewire;

beforeEach(function () {
    [$this->ann, $this->bob] = [User::factory()->create(['name' => 'Ann']), User::factory()->create(['name' => 'Bob'])];
    $this->market = app(MarketplaceService::class);
    $this->safety = app(MessageSafetyService::class);
});

test('a block stops messages both ways until it is lifted', function () {
    $conversation = $this->market->conversationWith($this->ann, $this->bob);
    $this->market->sendMessage($conversation, $this->bob, 'Hi');
    $this->safety->block($this->ann, $this->bob);

    expect(fn () => $this->market->sendMessage($conversation, $this->ann, 'Hey'))->toThrow(MarketplaceException::class, 'You blocked Bob')
        ->and(fn () => $this->market->sendMessage($conversation, $this->bob, 'Hey'))->toThrow(MarketplaceException::class, "Ann isn't accepting messages")
        ->and(Message::count())->toBe(1);

    $this->safety->unblock($this->ann, $this->bob);
    $this->market->sendMessage($conversation, $this->bob, 'Back');
    expect(Message::count())->toBe(2);
});

test('a block hides both members from search and stops new conversations', function () {
    $this->safety->block($this->ann, $this->bob);

    expect(User::messageableBy($this->ann, 'Bob')->count())->toBe(0)
        ->and(User::messageableBy($this->bob, 'Ann')->count())->toBe(0)
        ->and(fn () => $this->market->conversationWith($this->bob, $this->ann))->toThrow(MarketplaceException::class);

    Livewire::actingAs($this->bob)->test(UserProfile::class, ['user' => $this->ann->slug])->call('messageMember')->assertNoRedirect();
    expect(Conversation::count())->toBe(0);
});

test('a block stops offers and withdraws pending ones', function () {
    $card = UserCard::factory()->for($this->ann)->forSale(20)->create();
    $conversation = $this->market->conversationAbout($this->bob, $card);
    $offer = $this->market->makeOffer($conversation, $this->bob, OfferType::Cash, 10, null);

    $this->safety->block($this->ann, $this->bob);

    expect($offer->fresh()->status)->toBe(OfferStatus::Withdrawn)
        ->and(fn () => $this->market->makeOffer($conversation, $this->bob, OfferType::Cash, 12, null))->toThrow(MarketplaceException::class)
        ->and(fn () => $this->market->conversationAbout($this->bob, $card))->toThrow(MarketplaceException::class);
});

test('members choose who can message them', function (MessagePrivacy $privacy, bool $follows, bool $allowed) {
    $this->ann->update(['message_privacy' => $privacy]);
    if ($follows) {
        $this->ann->follow($this->bob);
    }

    expect(User::messageableBy($this->bob, 'Ann')->exists())->toBe($allowed);

    if ($allowed) {
        expect($this->market->conversationWith($this->bob, $this->ann)->exists)->toBeTrue();
    } else {
        expect(fn () => $this->market->conversationWith($this->bob, $this->ann))->toThrow(MarketplaceException::class);
    }
})->with([
    'everyone' => [MessagePrivacy::Everyone, false, true],
    'following, not followed' => [MessagePrivacy::Following, false, false],
    'following, followed' => [MessagePrivacy::Following, true, true],
    'no one' => [MessagePrivacy::NoOne, true, false],
]);

test('closed inboxes still get replies and questions about listed cards', function () {
    $this->ann->update(['message_privacy' => MessagePrivacy::NoOne]);

    $direct = $this->market->conversationWith($this->ann, $this->bob);
    expect(fn () => $this->market->sendMessage($direct, $this->bob, 'First'))->toThrow(MarketplaceException::class);
    $this->market->sendMessage($direct, $this->ann, 'Hello');
    $this->market->sendMessage($direct, $this->bob, 'Reply');

    $listing = $this->market->conversationAbout($this->bob, UserCard::factory()->for($this->ann)->forSale(5)->create());
    $this->market->sendMessage($listing, $this->bob, 'Still available?');

    expect(Message::count())->toBe(3);
});

test('images cannot be shared in messages', function (string $body) {
    $conversation = $this->market->conversationWith($this->ann, $this->bob);

    expect(fn () => $this->market->sendMessage($conversation, $this->ann, $body))->toThrow(MarketplaceException::class, "Images can't be shared")
        ->and(Message::count())->toBe(0);
})->with([
    'image link' => 'look https://example.com/pic.JPG',
    'image link with query' => 'https://example.com/a/b.png?size=2',
    'bare domain' => 'example.com/photo.webp',
    'image host' => 'https://imgur.com/abc123',
    'image host subdomain' => 'i.imgur.com/abc',
    'google photos' => 'https://photos.app.goo.gl/xyz',
    'embedded data' => 'data:image/png;base64,AAAA',
    'html' => '<img src=x>',
    'markdown' => '![me](https://example.com/x)',
]);

test('ordinary text and links are still allowed', function (string $body) {
    $conversation = $this->market->conversationWith($this->ann, $this->bob);
    $this->market->sendMessage($conversation, $this->ann, $body);

    expect(Message::sole()->body)->toBe($body);
})->with([
    'plain' => 'Got your png grading list? I sent the jpg index.',
    'site link' => 'https://knuckleball.app/players/mark-grace',
    'tracking' => 'USPS 9400 1000 0000 www.usps.com/track',
]);

test('trade offers and reviews cannot carry images either', function () {
    $card = UserCard::factory()->for($this->ann)->forSale(20)->create();
    $conversation = $this->market->conversationAbout($this->bob, $card);

    expect(fn () => $this->market->makeOffer($conversation, $this->bob, OfferType::Trade, null, 'See https://imgur.com/a'))->toThrow(MarketplaceException::class, 'Images');

    $offer = $this->market->makeOffer($conversation, $this->bob, OfferType::Cash, 10, null);
    $this->market->accept($offer, $this->ann);
    $this->market->complete($offer, $this->ann);
    expect(fn () => $this->market->review($offer->fresh(), $this->bob, 5, 'https://x.com/a.png'))->toThrow(MarketplaceException::class, 'Images');
});

test('the api rejects files and shows why', function () {
    $conversation = $this->market->conversationWith($this->ann, $this->bob);
    Sanctum::actingAs($this->ann);

    $this->postJson(route('api.v1.conversations.messages.store', $conversation), ['body' => 'Hi', 'image' => 'x'])->assertJsonValidationErrors(['image']);
    $this->postJson(route('api.v1.conversations.messages.store', $conversation), ['body' => 'https://imgur.com/a'])->assertStatus(422);
    expect(Message::count())->toBe(0);
});

test('the conversation page explains a rejected image and keeps the draft', function () {
    $conversation = $this->market->conversationWith($this->ann, $this->bob);

    Livewire::actingAs($this->ann)->test(ShowConversation::class, ['conversation' => $conversation])
        ->set('body', 'https://imgur.com/a')
        ->call('send')
        ->assertSet('body', 'https://imgur.com/a')
        ->assertSee("Images can't be shared in messages. Remove");
});

test('reporting saves the conversation for admins and can block', function () {
    $conversation = $this->market->conversationWith($this->bob, $this->ann);
    $this->market->sendMessage($conversation, $this->bob, 'Rude words');

    $component = Livewire::actingAs($this->ann)->test(ShowConversation::class, ['conversation' => $conversation])
        ->call('report')->assertHasErrors('reportReason')
        ->set('reportReason', 'harassment')->set('reportDetails', 'Not ok')->call('report')->assertHasNoErrors()
        ->assertSee('Our team will review');

    $report = MessageReport::sole();
    expect($report->reason)->toBe(MessageReportReason::Harassment)
        ->and($report->reported_user_id)->toBe($this->bob->id)
        ->and($report->transcript[0]['body'])->toBe('Rude words')
        ->and($this->ann->hasBlocked($this->bob))->toBeTrue();

    $component->set('reportReason', 'spam')->call('report');
    expect(MessageReport::count())->toBe(1);

    $this->bob->delete();
    expect($report->fresh()->transcript[0]['body'])->toBe('Rude words');
});

test('only people in a conversation can report it', function () {
    $conversation = $this->market->conversationWith($this->bob, $this->ann);

    Sanctum::actingAs(User::factory()->create());
    $this->postJson(route('api.v1.conversations.report', $conversation), ['reason' => 'spam'])->assertForbidden();
    expect(MessageReport::count())->toBe(0);
});

test('the app can block, unblock, report and set privacy', function () {
    $conversation = $this->market->conversationWith($this->bob, $this->ann);
    Sanctum::actingAs($this->ann);

    $this->postJson(route('api.v1.members.block', $this->bob))->assertNoContent();
    $this->getJson(route('api.v1.blocks.index'))->assertJsonPath('data.0.id', $this->bob->id);
    $this->getJson(route('api.v1.conversations.show', $conversation))->assertJsonPath('data.i_blocked', true);
    $this->deleteJson(route('api.v1.members.unblock', $this->bob))->assertNoContent();
    $this->getJson(route('api.v1.blocks.index'))->assertJsonCount(0, 'data');

    $this->postJson(route('api.v1.conversations.report', $conversation), ['reason' => 'scam', 'block' => true])->assertCreated();
    expect($this->ann->hasBlocked($this->bob))->toBeTrue();

    $this->patchJson(route('api.v1.me.message-privacy'), ['message_privacy' => 'no_one'])->assertOk();
    $this->getJson(route('api.v1.me'))->assertJsonPath('data.message_privacy', 'no_one');
    $this->patchJson(route('api.v1.me.message-privacy'), ['message_privacy' => 'nope'])->assertJsonValidationErrors(['message_privacy']);
    $this->postJson(route('api.v1.members.block', $this->ann))->assertStatus(422);
});

test('message settings live in the inbox', function () {
    $this->safety->block($this->ann, $this->bob);

    Livewire::actingAs($this->ann)->test(MessagesInbox::class)
        ->set('settingsOpen', true)->assertSee('Bob')
        ->set('messagePrivacy', 'following')
        ->call('unblock', $this->bob->id)->assertSee("You haven't blocked anyone.", false);

    expect($this->ann->fresh()->message_privacy)->toBe(MessagePrivacy::Following)
        ->and($this->ann->hasBlocked($this->bob))->toBeFalse();
});

test('only admins can read and resolve reports', function () {
    $conversation = $this->market->conversationWith($this->bob, $this->ann);
    $report = $this->safety->report($conversation, $this->ann, MessageReportReason::Spam, null);
    $admin = User::factory()->isSuperAdmin()->create();
    $editor = User::factory()->create(['role' => Role::EDITOR]);

    expect($editor->can('viewAny', MessageReport::class))->toBeFalse();

    $this->actingAs($admin);
    Filament::setCurrentPanel(Filament::getPanel('cp'));
    Livewire::test(ListMessageReports::class)
        ->assertCanSeeTableRecords([$report])
        ->callTableAction('resolve', $report);

    expect($report->fresh()->resolved_by_id)->toBe($admin->id);

    $this->actingAs($editor);
    Livewire::test(ListMessageReports::class)->assertForbidden();
});
