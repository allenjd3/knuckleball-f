<?php

use App\Enums\AddressType;
use App\Models\Address;
use App\Models\Player;

test('new addresses default to mailing addresses', function () {
    $player = Player::factory()->create();

    $address = Address::factory()->create(['signer_id' => $player->signer->id]);

    expect($address->type)->toBe(AddressType::Mail)
        ->and($address->fresh()->type)->toBe(AddressType::Mail)
        ->and($address->isEmail())->toBeFalse();
});

test('email contacts are recognised as email', function () {
    $player = Player::factory()->create();

    $address = Address::factory()->email()->create(['signer_id' => $player->signer->id]);

    expect($address->fresh()->type)->toBe(AddressType::Email)
        ->and($address->isEmail())->toBeTrue();
});

test('the mailing and email scopes split addresses by type', function () {
    $player = Player::factory()->create();
    $mailing = Address::factory()->create(['signer_id' => $player->signer->id]);
    $email = Address::factory()->email()->create(['signer_id' => $player->signer->id]);

    expect(Address::query()->mailing()->pluck('id')->all())->toBe([$mailing->id])
        ->and(Address::query()->email()->pluck('id')->all())->toBe([$email->id]);
});

test('the live scope excludes unpublished, rejected and expired addresses', function () {
    $player = Player::factory()->create();
    $live = Address::factory()->published()->create(['signer_id' => $player->signer->id]);
    Address::factory()->create(['signer_id' => $player->signer->id]);
    Address::factory()->published()->create(['signer_id' => $player->signer->id, 'rejected' => true]);
    Address::factory()->published()->create(['signer_id' => $player->signer->id, 'expires_at' => now()->subDay()]);

    expect(Address::query()->live()->pluck('id')->all())->toBe([$live->id]);
});
