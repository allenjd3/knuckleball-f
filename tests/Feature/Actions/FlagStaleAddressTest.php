<?php

use App\Actions\FlagStaleAddress;
use App\Enums\FailureReason;
use App\Filament\Resources\AddressResource\Pages\ListAddresses;
use App\Livewire\FeedComposer;
use App\Livewire\ShowPlayer;
use App\Livewire\UserProfile;
use App\Models\Address;
use App\Models\FeeMaterial;
use App\Models\Player;
use App\Models\PostalMail;
use App\Models\User;
use Filament\Actions\Testing\TestAction;
use Livewire\Livewire;

function rtsReport(Player $player, array $state = []): PostalMail
{
    return PostalMail::factory()->failed()->create([
        'signer_id' => $player->signer->id,
        'failure_reason' => FailureReason::ReturnToSender,
        'date_sent' => now()->subDays(3),
        ...$state,
    ]);
}

function currentAddressFor(Player $player): Address
{
    return Address::factory()->published()->create([
        'signer_id' => $player->signer->id,
        'published_at' => now()->subMonth(),
    ]);
}

it('leaves the address alone after one report', function () {
    $player = Player::factory()->create();
    $address = currentAddressFor($player);
    rtsReport($player);

    FlagStaleAddress::execute($player->signer);

    expect($address->fresh())
        ->rts_flagged_at->toBeNull()
        ->expires_at->toBeNull();
});

it('flags the address once two collectors report return to sender', function () {
    $player = Player::factory()->create();
    $address = currentAddressFor($player);
    rtsReport($player);
    rtsReport($player);

    FlagStaleAddress::execute($player->signer);

    expect($address->fresh())
        ->rts_flagged_at->not->toBeNull()
        ->expires_at->toBeNull()
        ->and($player->fresh()->address()?->id)->toBe($address->id);
});

it('expires the address once three collectors report return to sender', function () {
    $player = Player::factory()->create();
    $address = currentAddressFor($player);
    rtsReport($player);
    rtsReport($player);
    rtsReport($player);

    FlagStaleAddress::execute($player->signer);

    expect($address->fresh())
        ->rts_flagged_at->not->toBeNull()
        ->isExpired()->toBeTrue()
        ->and($player->fresh()->address())->toBeNull();
});

it('counts each collector once', function () {
    $player = Player::factory()->create();
    $address = currentAddressFor($player);
    $first = rtsReport($player);
    rtsReport($player, ['user_id' => $first->user_id]);
    rtsReport($player, ['user_id' => $first->user_id]);

    FlagStaleAddress::execute($player->signer);

    expect(FlagStaleAddress::reportCount($address))->toBe(1)
        ->and($address->fresh()->rts_flagged_at)->toBeNull();
});

it('ignores reports sent before the address was published and other failure reasons', function () {
    $player = Player::factory()->create();
    $address = currentAddressFor($player);
    rtsReport($player, ['date_sent' => now()->subMonths(2)]);
    rtsReport($player, ['date_sent' => now()->subMonths(2)]);
    rtsReport($player, ['failure_reason' => FailureReason::Declined]);
    rtsReport($player);

    FlagStaleAddress::execute($player->signer);

    expect(FlagStaleAddress::reportCount($address))->toBe(1)
        ->and($address->fresh()->rts_flagged_at)->toBeNull();
});

it('only checks after a new return to sender report is saved', function () {
    $player = Player::factory()->create();
    $address = currentAddressFor($player);
    rtsReport($player);
    $report = rtsReport($player);

    $report->fresh()->update(['comment' => 'Edited note']);
    FlagStaleAddress::afterFailure($report->fresh());

    expect($address->fresh()->rts_flagged_at)->toBeNull();

    FlagStaleAddress::afterFailure($report);

    expect($address->fresh()->rts_flagged_at)->not->toBeNull();
});

it('flags the address when a send is marked return to sender on the player page', function () {
    $player = Player::factory()->create();
    $address = currentAddressFor($player);
    rtsReport($player);
    $postalMail = PostalMail::factory()->unReturned()->create(['signer_id' => $player->signer->id, 'date_sent' => now()->subDays(3)]);

    Livewire::actingAs($postalMail->user)->test(ShowPlayer::class, ['player' => $player])
        ->callAction(TestAction::make('edit')->table($postalMail), [
            'is_failed' => true,
            'failure_reason' => FailureReason::ReturnToSender->value,
        ])
        ->assertHasNoActionErrors();

    expect($address->fresh()->rts_flagged_at)->not->toBeNull();
});

it('flags the address when a failed send is logged from the feed composer', function () {
    $player = Player::factory()->create();
    $address = currentAddressFor($player);
    rtsReport($player);
    $postalMail = PostalMail::factory()->unReturned()->create(['signer_id' => $player->signer->id, 'date_sent' => now()->subDays(3)]);

    Livewire::actingAs($postalMail->user)->test(FeedComposer::class)
        ->callAction('logReturn', [
            'postal_mail_id' => $postalMail->id,
            'is_failed' => true,
            'failure_reason' => FailureReason::ReturnToSender->value,
            'returned_date' => now()->format('Y-m-d'),
        ])
        ->assertHasNoActionErrors();

    expect($address->fresh()->rts_flagged_at)->not->toBeNull();
});

it('flags the address when old failures are labeled return to sender', function () {
    $player = Player::factory()->create();
    $address = currentAddressFor($player);
    rtsReport($player);
    $postalMail = PostalMail::factory()->failed()->create(['signer_id' => $player->signer->id, 'date_sent' => now()->subDays(3)]);

    Livewire::actingAs($postalMail->user)->test(UserProfile::class, ['user' => $postalMail->user->slug])
        ->callAction('labelFailures', data: [
            'reasons' => [$postalMail->id => FailureReason::ReturnToSender->value],
        ])
        ->assertHasNoActionErrors();

    expect($address->fresh()->rts_flagged_at)->not->toBeNull();
});

it('warns on the player page when the address is flagged', function () {
    $player = Player::factory()->create();
    currentAddressFor($player)->update(['rts_flagged_at' => now()]);
    rtsReport($player);
    rtsReport($player);

    Livewire::actingAs(User::factory()->isSuperAdmin()->create())->test(ShowPlayer::class, ['player' => $player])
        ->assertSee('2 collectors recently had mail to this address returned to sender.');
});

it('lets admins find flagged addresses and restore them', function () {
    $this->actingAs(User::factory()->isSuperAdmin()->create());
    $player = Player::factory()->create();
    $flagged = currentAddressFor($player);
    $flagged->update(['rts_flagged_at' => now(), 'expires_at' => now()->subMinute()]);
    $other = Address::factory()->published()->create(['signer_id' => Player::factory()->create()->signer->id]);

    Livewire::test(ListAddresses::class)
        ->filterTable('rts_flagged')
        ->assertCanSeeTableRecords([$flagged])
        ->assertCanNotSeeTableRecords([$other])
        ->callAction(TestAction::make('restore')->table($flagged))
        ->assertHasNoActionErrors();

    expect($flagged->fresh())
        ->rts_flagged_at->toBeNull()
        ->expires_at->toBeNull()
        ->and($player->fresh()->address()?->id)->toBe($flagged->id);
});

it('flags the address when a return to sender send is created on the player page', function () {
    $player = Player::factory()->create();
    $address = currentAddressFor($player);
    rtsReport($player);
    $user = User::factory()->create();

    Livewire::actingAs($user)->test(ShowPlayer::class, ['player' => $player])
        ->callTableAction('createPostalMail', data: [
            'fee_material_id' => FeeMaterial::factory()->create()->id,
            'date_sent' => now()->subDays(3),
            'is_failed' => true,
            'failure_reason' => FailureReason::ReturnToSender->value,
        ])
        ->assertHasNoTableActionErrors();

    expect($address->fresh()->rts_flagged_at)->not->toBeNull();
});
