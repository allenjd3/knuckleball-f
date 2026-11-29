<?php

use App\Livewire\ShowPlayer;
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

    Livewire::test(ShowPlayer::class, ['player' => $player])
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
