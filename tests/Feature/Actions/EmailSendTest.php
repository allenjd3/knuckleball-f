<?php

use App\Actions\CreateFeedItem;
use App\Enums\SendMethod;
use App\Livewire\FeedComposer;
use App\Livewire\ShowPlayer;
use App\Livewire\UserProfile;
use App\Models\FeeMaterial;
use App\Models\Player;
use App\Models\PostalMail;
use App\Models\User;
use Livewire\Livewire;

test('sends default to mail', function () {
    $postalMail = PostalMail::factory()->create();

    expect($postalMail->method)->toBe(SendMethod::Mail)
        ->and($postalMail->fresh()->method)->toBe(SendMethod::Mail);
});

test('a send logged from the feed composer defaults to mail', function () {
    $user = User::factory()->create();
    $player = Player::factory()->create();

    Livewire::actingAs($user)->test(FeedComposer::class)
        ->callAction('logSend', data: [
            'player_id' => $player->id,
            'date_sent' => now()->toDateString(),
            'fee_material_id' => FeeMaterial::factory()->create()->id,
        ])
        ->assertHasNoActionErrors();

    $postalMail = PostalMail::sole();

    expect($postalMail->method)->toBe(SendMethod::Mail)
        ->and($postalMail->feeds()->sole()->meta['send_method'])->toBe('mail');
});

test('a send can be logged as an email request from the feed composer', function () {
    $user = User::factory()->create();
    $player = Player::factory()->create();

    Livewire::actingAs($user)->test(FeedComposer::class)
        ->callAction('logSend', data: [
            'player_id' => $player->id,
            'method' => SendMethod::Email->value,
            'date_sent' => now()->toDateString(),
            'fee_material_id' => FeeMaterial::factory()->create()->id,
        ])
        ->assertHasNoActionErrors();

    $postalMail = PostalMail::sole();

    expect($postalMail->method)->toBe(SendMethod::Email)
        ->and($postalMail->signer->is($player->signer))->toBeTrue()
        ->and($postalMail->feeds()->sole()->meta['send_method'])->toBe('email');
});

test('a send can be logged as an email request from the player page', function () {
    $user = User::factory()->create();
    $player = Player::factory()->create();

    Livewire::actingAs($user)->test(ShowPlayer::class, ['player' => $player])
        ->callTableAction('createPostalMail', data: [
            'method' => SendMethod::Email->value,
            'date_sent' => now()->toDateString(),
            'fee_material_id' => FeeMaterial::factory()->create()->id,
        ])
        ->assertHasNoTableActionErrors();

    $postalMail = $user->postalMails()->sole();

    expect($postalMail->method)->toBe(SendMethod::Email)
        ->and($postalMail->feeds()->sole()->meta['send_method'])->toBe('email');
});

test('the player page shows how each send went out', function () {
    $player = Player::factory()->create();
    PostalMail::factory()->unReturned()->byEmail()->create(['signer_id' => $player->signer->id]);

    Livewire::test(ShowPlayer::class, ['player' => $player])
        ->assertSee('By email request');
});

test('the feed says an email request was sent', function () {
    $postalMail = PostalMail::factory()->unReturned()->byEmail()->create();
    CreateFeedItem::execute($postalMail, $postalMail->comment);

    Livewire::test(UserProfile::class, ['user' => $postalMail->user->slug])
        ->assertSee('sent an email request to')
        ->assertDontSee('sent mail to');
});

test('the feed says mail was sent for a mailed send', function () {
    $postalMail = PostalMail::factory()->unReturned()->create();
    CreateFeedItem::execute($postalMail, $postalMail->comment);

    Livewire::test(UserProfile::class, ['user' => $postalMail->user->slug])
        ->assertSee('sent mail to')
        ->assertDontSee('sent an email request to');
});

test('feed items logged before send methods existed still say mail was sent', function () {
    $postalMail = PostalMail::factory()->unReturned()->create();
    $feed = CreateFeedItem::execute($postalMail, $postalMail->comment);
    $feed->update(['meta' => collect($feed->meta)->except('send_method')->all()]);

    Livewire::test(UserProfile::class, ['user' => $postalMail->user->slug])
        ->assertSee('sent mail to');
});
