<?php

use App\Enums\MessageReportReason;
use App\Enums\MessageViolation;
use App\Enums\OfferType;
use App\Enums\Role;
use App\Exceptions\MarketplaceException;
use App\Filament\Resources\MessageReportResource\Pages\ListMessageReports;
use App\Filament\Resources\UserResource\Pages\ListUsers;
use App\Livewire\ShowConversation;
use App\Models\CardSet;
use App\Models\Message;
use App\Models\MessageReport;
use App\Models\MessageStrike;
use App\Models\ModerationAction;
use App\Models\Pack;
use App\Models\User;
use App\Models\UserCard;
use App\Notifications\MessageReportReceived;
use App\Notifications\MessagingSuspended;
use App\Services\MarketplaceService;
use App\Services\MessageContentFilter;
use App\Services\MessageSafetyService;
use App\Services\MessagingModerator;
use Filament\Facades\Filament;
use Illuminate\Support\Facades\Notification;
use Illuminate\Validation\ValidationException;
use Laravel\Sanctum\Sanctum;
use Livewire\Livewire;

beforeEach(function () {
    $this->ann = User::factory()->create(['created_at' => now()->subYear()]);
    $this->bob = User::factory()->create(['created_at' => now()->subYear()]);
    $this->market = app(MarketplaceService::class);
    $this->moderator = app(MessagingModerator::class);
    $this->talk = fn () => $this->market->conversationWith($this->bob, $this->ann);
});

test('it recognizes what is not allowed', function (string $text, MessageViolation $expected) {
    expect(app(MessageContentFilter::class)->violation($text))->toBe($expected);
})->with([
    ['go to https://bit.ly/abc', MessageViolation::Link],
    ['cheapcards.com has it', MessageViolation::Link],
    ['notimgur.com is a store', MessageViolation::Link],
    ['https://usps.com.evil.net/track', MessageViolation::Link],
    ['https://fakeusps.com', MessageViolation::Link],
    ['call 434-555-0123', MessageViolation::ContactInfo],
    ['(434) 555-0123', MessageViolation::ContactInfo],
    ['4345550123', MessageViolation::ContactInfo],
    ['me@example.com', MessageViolation::ContactInfo],
    ['bob at gmail dot com', MessageViolation::ContactInfo],
    ['add me on snapchat', MessageViolation::ContactInfo],
    ['my discord is wax', MessageViolation::ContactInfo],
    ['How old are you?', MessageViolation::Safety],
    ['Don’t tell your parents', MessageViolation::Safety],
    ['pay me with gift cards', MessageViolation::Scam],
    ['send me the verification code', MessageViolation::Scam],
]);

test('it allows ordinary trade talk', function (string $text) {
    expect(app(MessageContentFilter::class)->violation($text))->toBeNull();
})->with([
    'Tracking is 9400 1000 0000 0000 0000 00',
    'https://tools.usps.com/go/track',
    'https://knuckleball.app/players/mark-grace',
    '1989 Donruss #17 for $12.50 shipped. Deal?',
    'Cert 12345678 and 1987 Topps 320',
    'Saw your Instagram post about Pop 10s',
    'How old is this card?',
    'Mail it to 2671 Rochester Ave, Hamilton, Ohio 45011',
    'PayPal or Venmo works for me',
    'Thanks.Will ship Monday',
]);

test('members accept the rules before writing', function () {
    $this->bob->update(['messaging_rules_accepted_at' => null]);
    $conversation = ($this->talk)();

    expect(fn () => $this->market->sendMessage($conversation, $this->bob, 'Hi'))->toThrow(MarketplaceException::class, 'messaging rules');

    Livewire::actingAs($this->bob)->test(ShowConversation::class, ['conversation' => $conversation])
        ->assertSee('13 or older')
        ->call('acceptRules')
        ->assertDontSee('13 or older')
        ->set('body', 'Hi')->call('send')->assertSet('error', '');

    expect(Message::count())->toBe(1);
});

test('a member cannot keep writing to someone who has not replied', function () {
    $conversation = ($this->talk)();
    foreach (['One', 'Two', 'Three'] as $body) {
        $this->market->sendMessage($conversation, $this->bob, $body);
    }

    expect(fn () => $this->market->sendMessage($conversation, $this->bob, 'Four'))->toThrow(MarketplaceException::class, 'Wait for a reply');

    $this->market->sendMessage($conversation, $this->ann, 'Hello');
    $this->market->sendMessage($conversation, $this->bob, 'Four');
    expect(Message::count())->toBe(5);
});

test('new accounts can only start a few conversations a day', function () {
    $new = User::factory()->create(['created_at' => now()]);
    foreach (User::factory()->count(3)->create() as $member) {
        $this->market->conversationWith($new, $member);
    }

    expect(fn () => $this->market->conversationWith($new, $this->ann))->toThrow(MarketplaceException::class, 'started a lot');
    expect($this->market->conversationWith($this->bob, $this->ann)->exists)->toBeTrue();

    $this->travel(25)->hours();
    expect($this->market->conversationWith($new, $this->ann)->exists)->toBeTrue();
});

test('the same message cannot be blasted to many members', function () {
    $members = User::factory()->count(4)->create();
    $send = fn (User $member) => $this->market->sendMessage($this->market->conversationWith($this->bob, $member), $this->bob, 'Check out my amazing store today!');
    $members->take(3)->each($send);

    expect(fn () => $send($members->last()))->toThrow(MarketplaceException::class, 'several members')
        ->and(MessageStrike::sole()->violation)->toBe(MessageViolation::Duplicate);
});

test('messages are limited per minute', function () {
    $conversation = ($this->talk)();
    $this->market->sendMessage($conversation, $this->ann, 'Hi');
    foreach (range(1, 15) as $i) {
        $this->market->sendMessage($conversation, $this->bob, "Note {$i}");
    }

    expect(fn () => $this->market->sendMessage($conversation, $this->bob, 'Again'))->toThrow(MarketplaceException::class, 'too quickly');
});

test('repeated refused messages pause messaging and alert admins once', function () {
    Notification::fake();
    $admin = User::factory()->isSuperAdmin()->create();
    $conversation = ($this->talk)();

    foreach (range(1, 5) as $i) {
        expect(fn () => $this->market->sendMessage($conversation, $this->bob, 'visit badsite.com'))->toThrow(MarketplaceException::class);
    }

    expect($this->bob->fresh()->isMessagingSuspended())->toBeTrue()
        ->and(MessageReport::sole()->reason)->toBe(MessageReportReason::Automatic)
        ->and(MessageReport::sole()->transcript)->toHaveCount(5)
        ->and(ModerationAction::sole()->admin_id)->toBeNull()
        ->and(fn () => $this->market->sendMessage($conversation, $this->bob->fresh(), 'Hi'))->toThrow(MarketplaceException::class, 'paused')
        ->and(Message::count())->toBe(0);

    Notification::assertSentToTimes($admin, MessageReportReceived::class, 1);
    Notification::assertSentTo($this->bob, MessagingSuspended::class);

    $this->travel(25)->hours();
    $this->market->sendMessage($conversation, $this->bob->fresh(), 'Hi');
    expect(Message::count())->toBe(1);
});

test('a safety concern alerts admins straight away', function () {
    Notification::fake();
    $admin = User::factory()->isSuperAdmin()->create();

    expect(fn () => $this->market->sendMessage(($this->talk)(), $this->bob, 'How old are you'))->toThrow(MarketplaceException::class);

    Notification::assertSentTo($admin, MessageReportReceived::class);
    expect($this->bob->fresh()->isMessagingSuspended())->toBeFalse();
});

test('suspended and unapproved members cannot start, write or offer', function (array $state) {
    $card = UserCard::factory()->for($this->ann)->forSale(20)->create();
    $listing = $this->market->conversationAbout($this->bob, $card);
    $this->bob->update($state);
    $bob = $this->bob->fresh();

    expect(fn () => $this->market->conversationWith($bob, $this->ann))->toThrow(MarketplaceException::class)
        ->and(fn () => $this->market->conversationAbout($bob, UserCard::factory()->for($this->ann)->forSale(5)->create()))->toThrow(MarketplaceException::class)
        ->and(fn () => $this->market->sendMessage($listing, $bob, 'Hi'))->toThrow(MarketplaceException::class)
        ->and(fn () => $this->market->makeOffer($listing, $bob, OfferType::Cash, 5, null))->toThrow(MarketplaceException::class);
})->with([
    'paused' => [['messaging_suspended_until' => '2030-01-01']],
    'unapproved' => [['published_at' => null]],
]);

test('admins suspend from a report, which is logged and resolved', function () {
    Notification::fake();
    $admin = User::factory()->isSuperAdmin()->create();
    $report = app(MessageSafetyService::class)->report(($this->talk)(), $this->ann, MessageReportReason::Harassment, null);

    $this->actingAs($admin);
    Filament::setCurrentPanel(Filament::getPanel('cp'));
    Livewire::test(ListMessageReports::class)
        ->callTableAction('suspendMessaging', $report, ['duration' => 'permanent', 'note' => 'Threats'])
        ->assertHasNoTableActionErrors();

    expect($this->bob->fresh()->isMessagingBanned())->toBeTrue()
        ->and($report->fresh()->resolved_by_id)->toBe($admin->id)
        ->and(ModerationAction::sole())->admin_id->toBe($admin->id)->note->toBe('Threats');

    Livewire::test(ListUsers::class)->callTableAction('liftSuspension', $this->bob);
    expect($this->bob->fresh()->isMessagingSuspended())->toBeFalse()
        ->and(ModerationAction::count())->toBe(2);
});

test('editors cannot suspend and admins cannot be suspended', function () {
    $admin = User::factory()->isSuperAdmin()->create();
    Filament::setCurrentPanel(Filament::getPanel('cp'));

    $this->actingAs($admin);
    Livewire::test(ListUsers::class)->assertTableActionHidden('suspendMessaging', $admin)->assertTableActionVisible('suspendMessaging', $this->bob);

    $this->actingAs(User::factory()->create(['role' => Role::EDITOR]));
    Livewire::test(ListUsers::class)->assertForbidden();
    Livewire::test(ListMessageReports::class)->assertForbidden();
});

test('members cannot file automatic reports', function () {
    Sanctum::actingAs($this->ann);
    $this->postJson(route('api.v1.conversations.report', ($this->talk)()), ['reason' => 'automatic'])->assertJsonValidationErrors(['reason']);
});

test('the app learns about rules and suspensions', function () {
    $conversation = ($this->talk)();
    $this->bob->update(['messaging_rules_accepted_at' => null, 'messaging_suspended_until' => User::messagingBanDate()]);
    Sanctum::actingAs($this->bob);

    $this->getJson(route('api.v1.conversations.show', $conversation))
        ->assertJsonPath('data.rules_required', true)
        ->assertJsonPath('data.standing_notice', 'Your messaging has been turned off for breaking the messaging rules.');

    $this->postJson(route('api.v1.me.messaging-rules'))->assertNoContent();
    expect($this->bob->fresh()->messaging_rules_accepted_at)->not->toBeNull();
});

test('public text across the site stays family friendly', function (Closure $write) {
    expect(fn () => $write($this->bob))->toThrow(ValidationException::class);
})->with([
    'comment' => [fn (User $user) => $user->comments()->create(['body' => 'what the fuck'])],
    'pack' => [fn (User $user) => Pack::create(['user_id' => $user->id, 'name' => 'Shit pack'])],
    'bio' => [fn (User $user) => $user->update(['bio' => 'asshole'])],
    'handle' => [fn (User $user) => $user->update(['handle' => 'bitch'])],
    'story' => [fn (User $user) => UserCard::factory()->for($user)->create(['story_note' => 'shit story'])],
]);

test('old text does not block unrelated edits and catalog sets are exempt', function () {
    $this->bob->newQuery()->whereKey($this->bob->id)->update(['bio' => 'shit']);
    $bob = $this->bob->fresh();
    $bob->update(['zip_code' => '24501']);

    expect($bob->fresh()->zip_code)->toBe('24501')
        ->and(CardSet::factory()->create(['name' => 'Bitch set', 'external_set_id' => 'kb:x'])->exists)->toBeTrue();
});
