<?php

use App\Livewire\ShowPlayer;
use App\Models\CardSet;
use App\Models\Player;
use App\Models\User;
use App\Models\UserCard;
use Livewire\Livewire;

test('the player page lists cards pro members have up for sale or trade', function () {
    $player = Player::factory()->published()->create();
    $pro = User::factory()->create(['pro_expires_at' => now()->addMonth()]);
    $free = User::factory()->create();

    $listed = UserCard::factory()->for($pro)->forSale(20)->create(['player_id' => $player->id]);
    UserCard::factory()->for($free)->forSale()->create(['player_id' => $player->id]);
    UserCard::factory()->for($pro)->create(['player_id' => $player->id]);
    UserCard::factory()->for($pro)->forSale()->create();

    Livewire::actingAs(User::factory()->create())->test(ShowPlayer::class, ['player' => $player])
        ->assertSee('Available from Members')
        ->assertSee('$20.00')
        ->assertSee('Message @' . $pro->handle)
        ->assertDontSee('@' . $free->handle);

    expect(Livewire::test(ShowPlayer::class, ['player' => $player])->get('cardsAvailableFromMembers')->pluck('id')->all())
        ->toBe([$listed->id]);
});

test('the marketplace module is hidden when nothing is listed', function () {
    $player = Player::factory()->published()->create();

    Livewire::test(ShowPlayer::class, ['player' => $player])->assertDontSee('Available from Members');
});

test('the player page lists the cards of that player in my collection', function () {
    $player = Player::factory()->published()->create();
    $me = User::factory()->create();
    $set = CardSet::factory()->create(['year' => 1989, 'manufacturer' => 'Donruss', 'name' => 'Baseball']);

    $signed = UserCard::factory()->for($me)->signed()->create(['player_id' => $player->id, 'card_set_id' => $set->id, 'card_number' => '33', 'storage_location' => 'Box 2, Row 1']);
    $unsigned = UserCard::factory()->for($me)->unsigned()->create(['player_id' => $player->id]);
    UserCard::factory()->for($me)->create();
    UserCard::factory()->create(['player_id' => $player->id]);

    $component = Livewire::actingAs($me)->test(ShowPlayer::class, ['player' => $player])
        ->assertSee('In Your Collection')
        ->assertSee('2 cards')
        ->assertSeeText('1989 Donruss Baseball #33')
        ->assertSee('Box 2, Row 1')
        ->assertSee('Autographed');

    expect($component->get('myCards')->pluck('id')->all())->toBe([$signed->id, $unsigned->id]);
});

test('the in your collection section is hidden without matching cards or when signed out', function () {
    $player = Player::factory()->published()->create();
    UserCard::factory()->create(['player_id' => $player->id]);

    Livewire::test(ShowPlayer::class, ['player' => $player])->assertDontSee('In Your Collection');
    Livewire::actingAs(User::factory()->create())->test(ShowPlayer::class, ['player' => $player])->assertDontSee('In Your Collection');
});

test('my own listings are not shown under available from members', function () {
    $player = Player::factory()->published()->create();
    $me = User::factory()->create(['pro_expires_at' => now()->addMonth()]);
    $other = User::factory()->create(['pro_expires_at' => now()->addMonth()]);
    UserCard::factory()->for($me)->forSale(45)->create(['player_id' => $player->id]);
    $theirs = UserCard::factory()->for($other)->forSale(12)->create(['player_id' => $player->id]);

    $component = Livewire::actingAs($me)->test(ShowPlayer::class, ['player' => $player]);

    expect($component->get('cardsAvailableFromMembers')->pluck('id')->all())->toBe([$theirs->id]);
    $component->assertDontSee('Message @' . $me->handle);
});

test('guests are asked to log in before messaging a seller', function () {
    $player = Player::factory()->published()->create();
    $pro = User::factory()->create(['pro_expires_at' => now()->addMonth()]);
    UserCard::factory()->for($pro)->forSale()->create(['player_id' => $player->id]);

    Livewire::test(ShowPlayer::class, ['player' => $player])
        ->assertSee('Log in to message @' . $pro->handle);
});
