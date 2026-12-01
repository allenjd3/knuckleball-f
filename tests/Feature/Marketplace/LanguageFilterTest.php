<?php

use App\Enums\MessageReportReason;
use App\Enums\OfferType;
use App\Exceptions\MarketplaceException;
use App\Models\Message;
use App\Models\MessageReport;
use App\Models\User;
use App\Models\UserCard;
use App\Notifications\MessageReportReceived;
use App\Notifications\OpenMessageReportsReminder;
use App\Services\LanguageFilter;
use App\Services\MarketplaceService;
use App\Services\MessageSafetyService;
use Illuminate\Support\Facades\Notification;

test('it catches offensive language and common dodges', function (string $text) {
    expect(app(LanguageFilter::class)->isOffensive($text))->toBeTrue();
})->with([
    'what the fuck', 'FUCKING hell', 'fuuuuck', 'f*ck you', 'f.u.c.k', 'f u c k', 'sh1t', 'bullsh!t', '$hit', 'assh0le',
    'bitches', 'Bítch', "fu\u{200B}ck", 'kys', 'kill yourself', 'send   nudes',
]);

test('it leaves ordinary hobby talk and player names alone', function (string $text) {
    expect(app(LanguageFilter::class)->isOffensive($text))->toBeFalse();
})->with([
    'Dick Allen and Dick Butkus', 'Rusty Kuntz signed two', 'Pete LaCock rookie', 'Rudy Gay and Tyson Gay', 'Randy Johnson',
    'Scunthorpe', 'classic bass assassin', 'cocktail in Cockburn', 'Is this as good as it gets?', 'shirt and shift knob',
    'Topps 1985 #55, $5 each', 'Mookie Wilson, Coco Crisp, Boof Bonser', 'Matsushita', 'damn fine card',
]);

test('offensive messages, offers and reviews are refused with a friendly reason', function () {
    [$ann, $bob] = User::factory()->count(2)->create();
    $market = app(MarketplaceService::class);
    $conversation = $market->conversationAbout($bob, UserCard::factory()->for($ann)->forSale(20)->create());

    expect(fn () => $market->sendMessage($conversation, $bob, 'this is shit'))->toThrow(MarketplaceException::class, 'family friendly')
        ->and(fn () => $market->makeOffer($conversation, $bob, OfferType::Trade, null, 'a bitch of a card'))->toThrow(MarketplaceException::class, 'family friendly')
        ->and(Message::count())->toBe(0);

    $offer = $market->makeOffer($conversation, $bob, OfferType::Cash, 10, null);
    $market->accept($offer, $ann);
    $market->complete($offer, $ann);
    expect(fn () => $market->review($offer->fresh(), $bob, 1, 'asshole'))->toThrow(MarketplaceException::class, 'family friendly');
});

test('a new report emails admins once without the messages', function () {
    Notification::fake();
    $admin = User::factory()->isSuperAdmin()->create();
    [$ann, $bob] = User::factory()->count(2)->create();
    $conversation = app(MarketplaceService::class)->conversationWith($bob, $ann);
    app(MarketplaceService::class)->sendMessage($conversation, $bob, 'Private words');

    $safety = app(MessageSafetyService::class);
    $safety->report($conversation, $ann, MessageReportReason::Spam, 'Quoting him: shit');
    $safety->report($conversation, $ann, MessageReportReason::Scam, null);

    Notification::assertSentToTimes($admin, MessageReportReceived::class, 1);
    Notification::assertNotSentTo([$ann, $bob], MessageReportReceived::class);

    $mail = (string) (new MessageReportReceived(MessageReport::sole()))->toMail($admin)->render();
    expect($mail)->toContain('message-reports')->not->toContain('Private words')->not->toContain('Quoting');
});

test('admins are reminded about reports left open', function () {
    Notification::fake();
    $admin = User::factory()->isSuperAdmin()->create();
    [$ann, $bob] = User::factory()->count(2)->create();
    $report = app(MessageSafetyService::class)->report(app(MarketplaceService::class)->conversationWith($bob, $ann), $ann, MessageReportReason::Spam, null);

    $this->artisan('notify:open-message-reports')->assertSuccessful();
    Notification::assertNotSentTo($admin, OpenMessageReportsReminder::class);

    $this->travel(13)->hours();
    $this->artisan('notify:open-message-reports')->assertSuccessful();
    Notification::assertSentTo($admin, OpenMessageReportsReminder::class, fn ($reminder) => $reminder->count === 1);

    $report->resolve($admin);
    $this->artisan('notify:open-message-reports')->assertSuccessful();
    Notification::assertSentToTimes($admin, OpenMessageReportsReminder::class, 1);
});
