<?php

use App\Enums\AddressType;
use App\Filament\Resources\AddressResource\Pages\CreateAddress;
use App\Filament\Resources\AddressResource\Pages\EditAddress;
use App\Filament\Resources\AddressResource\Pages\ListAddresses;
use App\Models\Address;
use App\Models\Player;
use App\Models\User;
use Livewire\Livewire;

use function Pest\Laravel\assertDatabaseHas;

beforeEach(function () {
    $this->actingAs(User::factory()->isSuperAdmin()->create());
});

it('creates an email contact without a mailing address', function () {
    $player = Player::factory()->create();

    Livewire::test(CreateAddress::class)
        ->fillForm([
            'type' => AddressType::Email->value,
            'email' => 'fanmail@example.com',
            'signer_id' => $player->signer->id,
        ])
        ->call('create')
        ->assertHasNoFormErrors();

    assertDatabaseHas(Address::class, [
        'type' => AddressType::Email->value,
        'email' => 'fanmail@example.com',
        'address_1' => null,
        'signer_id' => $player->signer->id,
    ]);
});

it('requires the mailing fields for a mailing address', function () {
    $player = Player::factory()->create();

    Livewire::test(CreateAddress::class)
        ->fillForm([
            'type' => AddressType::Mail->value,
            'signer_id' => $player->signer->id,
        ])
        ->call('create')
        ->assertHasFormErrors([
            'address_1' => 'required',
            'city' => 'required',
            'state' => 'required',
            'postal_code' => 'required',
        ]);
});

it('requires a valid email for an email contact', function () {
    $player = Player::factory()->create();

    Livewire::test(CreateAddress::class)
        ->fillForm([
            'type' => AddressType::Email->value,
            'email' => 'not-an-email',
            'signer_id' => $player->signer->id,
        ])
        ->call('create')
        ->assertHasFormErrors(['email' => 'email']);
});

it('shows the email field when editing an email contact', function () {
    $player = Player::factory()->create();
    $address = Address::factory()->published()->email()->create(['signer_id' => $player->signer->id]);

    Livewire::test(EditAddress::class, ['record' => $address->getRouteKey()])
        ->assertFormFieldVisible('email')
        ->assertFormFieldHidden('address_1')
        ->assertFormSet(['email' => $address->email]);
});

it('lists mailing addresses and email contacts together', function () {
    $player = Player::factory()->create();
    $mailing = Address::factory()->published()->create(['signer_id' => $player->signer->id]);
    $email = Address::factory()->published()->email()->create(['signer_id' => $player->signer->id]);

    Livewire::test(ListAddresses::class)
        ->assertCanSeeTableRecords([$mailing, $email])
        ->searchTable($email->email)
        ->assertCanSeeTableRecords([$email])
        ->assertCanNotSeeTableRecords([$mailing]);
});

it('clears the mailing fields when a contact is switched to email', function () {
    $address = Address::factory()->published()->create(['signer_id' => Player::factory()->create()->signer->id]);

    Livewire::test(EditAddress::class, ['record' => $address->getRouteKey()])
        ->fillForm([
            'type' => AddressType::Email->value,
            'email' => 'fanmail@example.com',
        ])
        ->call('save')
        ->assertHasNoFormErrors();

    expect($address->fresh())
        ->type->toBe(AddressType::Email)
        ->email->toBe('fanmail@example.com')
        ->address_1->toBeNull()
        ->city->toBeNull()
        ->state->toBeNull()
        ->postal_code->toBeNull();
});

it('clears the email when a contact is switched to mail', function () {
    $address = Address::factory()->published()->email()->create(['signer_id' => Player::factory()->create()->signer->id]);

    Livewire::test(EditAddress::class, ['record' => $address->getRouteKey()])
        ->fillForm([
            'type' => AddressType::Mail->value,
            'address_1' => '1 Main St',
            'city' => 'Springfield',
            'state' => 'IL',
            'postal_code' => '62701',
        ])
        ->call('save')
        ->assertHasNoFormErrors();

    expect($address->fresh())
        ->type->toBe(AddressType::Mail)
        ->email->toBeNull()
        ->address_1->toBe('1 Main St');
});
