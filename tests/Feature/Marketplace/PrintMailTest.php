<?php

use App\Livewire\PrintMail;
use App\Models\Address;
use App\Models\Player;
use App\Models\User;
use App\Models\UserCard;
use App\Services\MailingAddressBook;
use Livewire\Livewire;

function proMailer(array $attributes = []): User
{
    return User::factory()->create([
        'pro_expires_at' => now()->addMonth(),
        'mailing_name' => 'Dana Collector',
        'mailing_address_1' => '12 Elm St',
        'mailing_city' => 'Baltimore',
        'mailing_state' => 'MD',
        'mailing_postal_code' => '21201',
        ...$attributes,
    ]);
}

function playerWithAddress(string $name, array $address = []): Player
{
    $player = Player::factory()->published()->create(['name' => $name]);
    Address::factory()->published()->create([
        'signer_id' => $player->signer->id,
        'address_1' => '333 W Camden St',
        'address_2' => '',
        'city' => 'Baltimore',
        'state' => 'MD',
        'postal_code' => '21201',
        ...$address,
    ]);

    return $player;
}

test('printing is a pro feature', function () {
    $this->get(route('print.index'))->assertRedirect(route('login'));

    $this->actingAs(User::factory()->create())->get(route('print.index'))
        ->assertRedirect(route('billing.index') . '#pro');

    $this->actingAs(User::factory()->create())->get(route('print.mail', ['format' => 'envelopes']))
        ->assertRedirect(route('billing.index') . '#pro');
});

test('pro members can open the print page and save a return address', function () {
    $user = proMailer(['mailing_address_1' => null]);

    $this->actingAs($user)->get(route('print.index'))->assertOk()->assertSee('Print Envelopes & Labels');

    Livewire::actingAs($user)->test(PrintMail::class)
        ->set('mailing_address_1', '')
        ->call('saveReturnAddress')
        ->assertHasErrors(['mailing_address_1' => 'required'])
        ->set('mailing_address_1', '9 Oak Ave')
        ->call('saveReturnAddress')
        ->assertHasNoErrors()
        ->assertSet('returnAddressSaved', true);

    expect($user->fresh()->returnAddressLines())->toBe(['Dana Collector', '9 Oak Ave', 'Baltimore, MD 21201']);
});

test('the picker suggests players from unsigned cards and the watchlist', function () {
    $user = proMailer();
    $ready = playerWithAddress('Ready Rob');
    $watched = playerWithAddress('Watched Will');
    $noAddress = Player::factory()->published()->create(['name' => 'No Address Ned']);
    UserCard::factory()->for($user)->unsigned()->create(['player_id' => $ready->id]);
    UserCard::factory()->for($user)->unsigned()->create(['player_id' => $noAddress->id]);
    $user->watchlist()->attach($watched);

    $component = Livewire::actingAs($user)->test(PrintMail::class)
        ->assertSee('Ready Rob')
        ->assertSee('Watched Will')
        ->call('selectAllSuggestions');

    expect($component->get('selectedAddresses'))->toHaveCount(2)
        ->and($component->get('missingAddressCount'))->toBe(1);
    $component->assertSee("doesn't have a verified address yet");

    $component->call('toggle', $ready->id);
    expect($component->get('selectedAddresses'))->toHaveCount(1);
});

test('only addresses the member may see are printable', function () {
    $user = proMailer();
    $visible = playerWithAddress('Living Larry');
    $deceased = playerWithAddress('Late Lou');
    $deceased->update(['deceased_at' => now()->subYear()]);
    $unpublished = Player::factory()->published()->create();
    Address::factory()->create(['signer_id' => $unpublished->signer->id, 'published_at' => null]);

    $entries = app(MailingAddressBook::class)->forPlayers($user, [$visible->id, $deceased->id, $unpublished->id]);

    expect($entries->pluck('player.id')->all())->toBe([$visible->id])
        ->and($entries->first()['lines'])->toBe(['Living Larry', '333 W Camden St', 'Baltimore, MD 21201']);

    $unpublishedMember = proMailer(['published_at' => null]);
    expect(app(MailingAddressBook::class)->forPlayers($unpublishedMember, [$visible->id]))->toBeEmpty();
});

test('envelopes print the player address with the return address', function () {
    $user = proMailer();
    $player = playerWithAddress('Cal Ripken Jr.');

    $this->actingAs($user)->get(route('print.mail', ['format' => 'envelopes', 'players' => $player->id]))
        ->assertOk()
        ->assertSeeInOrder(['Dana Collector', '12 Elm St', 'Baltimore, MD 21201', 'Cal Ripken Jr.', '333 W Camden St'])
        ->assertSee('size: 9.5in 4.125in', false);
});

test('SASEs are addressed back to the member', function () {
    $user = proMailer();
    $player = playerWithAddress('Cal Ripken Jr.');

    $response = $this->actingAs($user)->get(route('print.mail', ['format' => 'sase', 'players' => $player->id]))->assertOk();

    $response->assertSee('12 Elm St')->assertDontSee('333 W Camden St');
});

test('label sheets print player addresses or a full sheet of return labels', function () {
    $user = proMailer();
    $players = collect(['A One', 'B Two', 'C Three'])->map(fn ($name) => playerWithAddress($name));

    $labels = $this->actingAs($user)->get(route('print.mail', ['format' => 'labels', 'players' => $players->pluck('id')->implode(',')]))->assertOk();
    expect(substr_count($labels->getContent(), 'class="label"'))->toBe(3);

    $returns = $this->actingAs($user)->get(route('print.mail', ['format' => 'return-labels']))->assertOk();
    expect(substr_count($returns->getContent(), 'class="label"'))->toBe(30);
});

test('printing envelopes needs a return address and at least one player', function () {
    $player = playerWithAddress('Cal Ripken Jr.');

    $this->actingAs(proMailer(['mailing_address_1' => null]))
        ->get(route('print.mail', ['format' => 'envelopes', 'players' => $player->id]))
        ->assertRedirect(route('print.index'));

    $this->actingAs(proMailer())
        ->get(route('print.mail', ['format' => 'labels', 'players' => '']))
        ->assertRedirect(route('print.index'));
});
