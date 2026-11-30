<?php

use App\Livewire\UserProfile;
use App\Models\CardSet;
use App\Models\Pack;
use App\Models\Player;
use App\Models\User;
use App\Models\UserCard;
use App\Models\WantList;
use App\Notifications\ListingMatchesYourList;
use App\Services\DuplicateCardService;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Notification;
use Laravel\Sanctum\Sanctum;
use Livewire\Livewire;

function copiesOf(User $user, CardSet $set, string $number, array $statuses): array
{
    return array_map(fn ($status) => UserCard::factory()->for($user)->{$status}()->create(['card_set_id' => $set->id, 'card_number' => $number]), $statuses);
}

test('duplicates keep the best copy and offer the rest', function () {
    $user = User::factory()->create();
    $set = CardSet::factory()->create();
    [$unsigned, $signed, $sent] = copiesOf($user, $set, '33', ['unsigned', 'signed', 'sent']);
    copiesOf($user, $set, '34', ['unsigned']);
    UserCard::factory()->for($user)->create(['card_set_id' => $set->id, 'card_number' => '33', 'parallel' => 'Gold']);

    $groups = app(DuplicateCardService::class)->groupsFor($user);

    expect($groups)->toHaveCount(1)
        ->and($groups->first()['keep']->id)->toBe($signed->id)
        ->and($groups->first()['spares']->pluck('id')->all())->toBe([$sent->id, $unsigned->id]);
});

test('listing duplicates lists every unlisted spare for trade', function () {
    Notification::fake();
    $user = User::factory()->create();
    $set = CardSet::factory()->create();
    [$keep, $spare] = copiesOf($user, $set, '1', ['signed', 'unsigned']);

    expect(app(DuplicateCardService::class)->listSparesForTrade($user))->toBe(1)
        ->and($spare->fresh())->is_for_sale_or_trade->toBeTrue()->trade_sale_note->toBe('Duplicate - open to trades')
        ->and($keep->fresh()->is_for_sale_or_trade)->toBeFalse()
        ->and(app(DuplicateCardService::class)->unlistedSpares($user))->toHaveCount(0);
});

test('the profile offers to list duplicates for trade', function () {
    Notification::fake();
    $user = User::factory()->create();
    $set = CardSet::factory()->create();
    copiesOf($user, $set, '7', ['unsigned', 'unsigned', 'unsigned']);

    Livewire::actingAs($user)->test(UserProfile::class, ['user' => $user->slug, 'tab' => 'collection'])
        ->assertSee('You have 2 duplicate cards')
        ->call('listDuplicatesForTrade')
        ->assertDontSee('duplicate cards');

    expect($user->userCards()->where('is_for_sale_or_trade', true)->count())->toBe(2);

    Livewire::actingAs(User::factory()->create())->test(UserProfile::class, ['user' => $user->slug])
        ->assertDontSee('duplicate card');
});

test('the duplicates api groups and lists spares', function () {
    Notification::fake();
    $user = User::factory()->create();
    $set = CardSet::factory()->create();
    copiesOf($user, $set, '9', ['signed', 'unsigned']);

    Sanctum::actingAs($user);
    $this->getJson(route('api.v1.collection.duplicates'))->assertJsonCount(1, 'data')->assertJsonCount(1, 'data.0.spares');
    $this->postJson(route('api.v1.collection.duplicates.list'))->assertJsonPath('listed', 1);
});

test('listing a card alerts members hunting that player', function () {
    Notification::fake();
    Http::fake();
    $player = Player::factory()->create();
    $seller = User::factory()->create(['pro_expires_at' => now()->addMonth()]);

    $wantListUser = User::factory()->create(['expo_push_token' => 'ExponentPushToken[want]']);
    WantList::create(['user_id' => $wantListUser->id, 'name' => 'Orioles', 'is_public' => true])->players()->attach($player);
    $packUser = User::factory()->create();
    Pack::factory()->for($packUser)->create()->players()->attach($player);
    $watcher = User::factory()->create();
    $watcher->watchlist()->attach($player);
    $uninterested = User::factory()->create();
    $seller->watchlist()->attach($player);

    $card = UserCard::factory()->for($seller)->create(['player_id' => $player->id]);
    Notification::assertNothingSent();

    $card->update(['is_for_sale_or_trade' => true, 'asking_price' => 25]);

    Notification::assertSentTo([$wantListUser, $packUser, $watcher], ListingMatchesYourList::class);
    Notification::assertNotSentTo([$uninterested, $seller], ListingMatchesYourList::class);
    Http::assertSent(fn ($request) => collect($request->data())->pluck('to')->all() === ['ExponentPushToken[want]']
        && str_contains($request->data()[0]['body'], 'Listed for $25.00'));
});

test('listings by free members do not trigger alerts', function () {
    Notification::fake();
    $player = Player::factory()->create();
    $watcher = User::factory()->create();
    $watcher->watchlist()->attach($player);

    UserCard::factory()->forSale()->create(['player_id' => $player->id]);

    Notification::assertNothingSent();
});
