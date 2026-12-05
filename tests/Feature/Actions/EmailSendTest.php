<?php

use App\Actions\CreateFeedItem;
use App\Enums\FailureReason;
use App\Enums\SendMethod;
use App\Livewire\FeedComposer;
use App\Livewire\ShowPlayer;
use App\Livewire\UserProfile;
use App\Models\FeeMaterial;
use App\Models\Player;
use App\Models\PostalMail;
use App\Models\User;
use Filament\Actions\Testing\TestAction;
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

test('an email request cannot be logged as returned to sender', function () {
    $postalMail = PostalMail::factory()->unReturned()->byEmail()->create();

    Livewire::actingAs($postalMail->user)->test(FeedComposer::class)
        ->callAction('logReturn', [
            'postal_mail_id' => $postalMail->id,
            'is_failed' => true,
            'failure_reason' => FailureReason::ReturnToSender->value,
            'returned_date' => now()->subDay()->toDateString(),
        ])
        ->assertHasActionErrors(['failure_reason']);

    expect($postalMail->fresh()->is_failed)->toBeFalse();
});

test('a mailed send can still be logged as returned to sender', function () {
    $postalMail = PostalMail::factory()->unReturned()->create();

    Livewire::actingAs($postalMail->user)->test(FeedComposer::class)
        ->callAction('logReturn', [
            'postal_mail_id' => $postalMail->id,
            'is_failed' => true,
            'failure_reason' => FailureReason::ReturnToSender->value,
            'returned_date' => now()->subDay()->toDateString(),
        ])
        ->assertHasNoActionErrors();

    expect($postalMail->fresh()->failure_reason)->toBe(FailureReason::ReturnToSender);
});

test('a new email request cannot be logged as returned to sender from the player page', function () {
    $user = User::factory()->create();
    $player = Player::factory()->create();

    Livewire::actingAs($user)->test(ShowPlayer::class, ['player' => $player])
        ->callAction(TestAction::make('createPostalMail')->table(), data: [
            'method' => SendMethod::Email->value,
            'date_sent' => now()->subWeek()->toDateString(),
            'fee_material_id' => FeeMaterial::factory()->create()->id,
            'is_failed' => true,
            'failure_reason' => FailureReason::ReturnToSender->value,
        ])
        ->assertHasActionErrors(['failure_reason']);

    expect(PostalMail::count())->toBe(0);
});

test('the send method can be corrected from the player page', function () {
    $player = Player::factory()->create();
    $postalMail = PostalMail::factory()->unReturned()->byEmail()->create(['signer_id' => $player->signer->id]);
    CreateFeedItem::execute($postalMail, $postalMail->comment);

    Livewire::actingAs($postalMail->user)->test(ShowPlayer::class, ['player' => $player])
        ->callAction(TestAction::make('edit')->table($postalMail), data: [
            'method' => SendMethod::Mail->value,
        ])
        ->assertHasNoActionErrors();

    expect($postalMail->fresh()->method)->toBe(SendMethod::Mail)
        ->and($postalMail->feeds()->sole()->meta['send_method'])->toBe('mail');
});

test('the label-failures prompt does not offer return to sender for email requests', function () {
    $user = User::factory()->create();
    $postalMail = PostalMail::factory()->for($user)->failed()->byEmail()->create();

    Livewire::actingAs($user)->test(UserProfile::class, ['user' => $user->slug])
        ->callAction('labelFailures', data: [
            'reasons' => [$postalMail->id => FailureReason::ReturnToSender->value],
        ])
        ->assertHasActionErrors(["reasons.{$postalMail->id}"]);

    expect($postalMail->fresh()->failure_reason)->toBeNull();
});

test('the pending send picker says how each send went out', function () {
    $postalMail = PostalMail::factory()->unReturned()->byEmail()->create();

    Livewire::actingAs($postalMail->user)->test(FeedComposer::class)
        ->mountAction('logReturn')
        ->assertFormFieldExists('postal_mail_id', 'mountedActionSchema0', fn ($field): bool => str_contains((string) collect($field->getOptions())->first(), 'By email request'));
});
