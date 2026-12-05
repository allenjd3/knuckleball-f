<?php

use App\Actions\CreateFeedItem;
use App\Enums\AddressType;
use App\Enums\FailureReason;
use App\Jobs\GenerateReturnCard;
use App\Livewire\ShowPlayer;
use App\Models\Address;
use App\Models\Feed;
use App\Models\FeeMaterial;
use App\Models\Player;
use App\Models\PostalMail;
use App\Models\User;
use Filament\Actions\Testing\TestAction;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Storage;

test('guests cannot see a player photo', function () {
    $player = Player::factory()->published()->create();
    $player->media()->create(['url' => 'avatars/test.jpg']);

    $this->get(route('players.show', $player->slug))
        ->assertDontSee('avatars/test.jpg')
        ->assertSeeText('to view photo');
});

test('authenticated users can see a player photo', function () {
    $user = User::factory()->create();
    $player = Player::factory()->published()->create();
    $player->media()->create(['url' => 'avatars/test.jpg']);

    $this->actingAs($user)
        ->get(route('players.show', $player->slug))
        ->assertSee('avatars/test.jpg')
        ->assertDontSeeText('to view photo');
});

test('it can create addresses', function () {
    $user = User::factory()->isSuperAdmin()->create();
    $player = Player::factory()->create();

    Livewire::actingAs($user)->test(ShowPlayer::class, ['player' => $player])
        ->callAction('createAddress', data: [
            'address_1' => '2671 Rochester Ave',
            'city' => 'Hamilton',
            'state' => 'Ohio',
            'postal_code' => '45011',
        ])
        ->assertHasNoActionErrors();
});

test('it can create a temporary address with an expiration date', function () {
    $user = User::factory()->isSuperAdmin()->create();
    $player = Player::factory()->create();
    $expiresAt = now()->addMonth()->startOfDay();

    Livewire::actingAs($user)->test(ShowPlayer::class, ['player' => $player])
        ->callAction('createAddress', data: [
            'address_1' => '2671 Rochester Ave',
            'city' => 'Hamilton',
            'state' => 'Ohio',
            'postal_code' => '45011',
            'expires_at' => $expiresAt->toDateString(),
        ])
        ->assertHasNoActionErrors();

    $this->assertDatabaseHas('addresses', [
        'address_1' => '2671 Rochester Ave',
        'expires_at' => $expiresAt,
    ]);
});

test('it can create a fee', function () {
    $user = User::factory()->isSuperAdmin()->create();
    $player = Player::factory()->create();
    $feeMaterial = FeeMaterial::factory()->create();

    Livewire::actingAs($user)->test(ShowPlayer::class, ['player' => $player])
        ->callAction('createFee', data: [
            'amount' => 23,
            'fee_material_id' => $feeMaterial->id,
        ])
        ->assertHasNoActionErrors();

    $this->assertTrue($player->fresh()->fees->pluck('amount')->contains(23));
});

it('can edit a postal mail', function () {
    $player = Player::factory()->create();
    $postalMail = PostalMail::factory()->state([
        'signer_id' => $player->signer->id,
        'returned_date' => null,
    ])->create();

    CreateFeedItem::execute($postalMail, $postalMail->comment);

    $returnedDate = now()->subDay();

    Livewire::actingAs($postalMail->user)->test(ShowPlayer::class, ['player' => $postalMail->player])
        ->callAction(TestAction::make('edit')->table($postalMail), ['returned_date' => $returnedDate->format('Y-m-d')])
        ->assertHasNoActionErrors();

    $this->assertEquals($returnedDate?->format('Y-m-d'), $postalMail->fresh()->returned_date?->format('Y-m-d'));
});

it('can add multiple cards to a postal mail in one submission', function () {
    Storage::fake('public');

    $player = Player::factory()->create();
    $postalMail = PostalMail::factory()->state([
        'signer_id' => $player->signer->id,
    ])->create();

    CreateFeedItem::execute($postalMail, $postalMail->comment);

    Livewire::actingAs($postalMail->user)->test(ShowPlayer::class, ['player' => $player])
        ->callAction(TestAction::make('createCard')->table($postalMail), [
            'cards' => [
                [
                    'manufacturer' => 'Donruss',
                    'series' => '1',
                    'year' => 1991,
                    'number' => '371',
                    'url' => [UploadedFile::fake()->image('card-1.jpg')],
                ],
                [
                    'manufacturer' => 'Topps',
                    'series' => '2',
                    'year' => 1992,
                    'number' => '55',
                    'url' => [UploadedFile::fake()->image('card-2.jpg')],
                ],
            ],
        ])
        ->assertHasNoActionErrors();

    expect($postalMail->fresh()->cards)->toHaveCount(2)
        ->and($postalMail->cards()->where('manufacturer', 'Donruss')->exists())->toBeTrue()
        ->and($postalMail->cards()->where('manufacturer', 'Topps')->exists())->toBeTrue();

    $postalMail->cards->each(
        fn ($card) => expect($card->media)->toHaveCount(1)
    );
});

it('can mark a postal mail as failed', function () {
    $player = Player::factory()->create();
    $postalMail = PostalMail::factory()->state([
        'signer_id' => $player->signer->id,
        'returned_date' => null,
    ])->create();

    CreateFeedItem::execute($postalMail, $postalMail->comment);

    Livewire::actingAs($postalMail->user)->test(ShowPlayer::class, ['player' => $postalMail->player])
        ->callAction(TestAction::make('edit')->table($postalMail), [
            'is_failed' => true,
            'failure_reason' => FailureReason::Declined->value,
        ])
        ->assertHasNoActionErrors();

    $this->assertTrue($postalMail->fresh()->is_failed);
});

it('shows a returned postal mail as failed and regenerates its share card when marked failed', function () {
    Queue::fake();

    $player = Player::factory()->create();
    $postalMail = PostalMail::factory()->returned()->create([
        'signer_id' => $player->signer->id,
    ]);

    CreateFeedItem::execute($postalMail, $postalMail->comment);

    Livewire::actingAs($postalMail->user)->test(ShowPlayer::class, ['player' => $player])
        ->callAction(TestAction::make('edit')->table($postalMail), [
            'is_failed' => true,
            'failure_reason' => FailureReason::Declined->value,
        ])
        ->assertHasNoActionErrors();

    $feed = Feed::query()
        ->where('feedable_type', PostalMail::class)
        ->where('feedable_id', $postalMail->id)
        ->firstOrFail();

    expect($feed->componentName())->toBe('feeds.failed-return-card');

    Queue::assertPushed(GenerateReturnCard::class, fn (GenerateReturnCard $job) => $job->postalMailId === $postalMail->id);
});

it('does not regenerate a share card when an unreturned postal mail is marked failed', function () {
    Queue::fake();

    $player = Player::factory()->create();
    $postalMail = PostalMail::factory()->unReturned()->create([
        'signer_id' => $player->signer->id,
    ]);

    CreateFeedItem::execute($postalMail, $postalMail->comment);

    Livewire::actingAs($postalMail->user)->test(ShowPlayer::class, ['player' => $player])
        ->callAction(TestAction::make('edit')->table($postalMail), [
            'is_failed' => true,
            'failure_reason' => FailureReason::Declined->value,
        ])
        ->assertHasNoActionErrors();

    Queue::assertNotPushed(GenerateReturnCard::class);
});

it('saves the failure reason when marking a postal mail as failed', function () {
    $player = Player::factory()->create();
    $postalMail = PostalMail::factory()->unReturned()->create(['signer_id' => $player->signer->id]);

    Livewire::actingAs($postalMail->user)->test(ShowPlayer::class, ['player' => $player])
        ->callAction(TestAction::make('edit')->table($postalMail), [
            'is_failed' => true,
            'failure_reason' => FailureReason::ReturnToSender->value,
        ])
        ->assertHasNoActionErrors();

    expect($postalMail->fresh()->failure_reason)->toBe(FailureReason::ReturnToSender);
});

it('requires a failure reason when marking a postal mail as failed', function () {
    $player = Player::factory()->create();
    $postalMail = PostalMail::factory()->unReturned()->create(['signer_id' => $player->signer->id]);

    Livewire::actingAs($postalMail->user)->test(ShowPlayer::class, ['player' => $player])
        ->callAction(TestAction::make('edit')->table($postalMail), [
            'is_failed' => true,
            'failure_reason' => null,
        ])
        ->assertHasActionErrors(['failure_reason' => 'required']);

    expect($postalMail->fresh()->is_failed)->toBeFalse();
});

it('clears the failure reason when a postal mail is no longer failed', function () {
    $player = Player::factory()->create();
    $postalMail = PostalMail::factory()->failed()->create([
        'signer_id' => $player->signer->id,
        'failure_reason' => FailureReason::Declined,
    ]);

    Livewire::actingAs($postalMail->user)->test(ShowPlayer::class, ['player' => $player])
        ->callAction(TestAction::make('edit')->table($postalMail), [
            'is_failed' => false,
        ])
        ->assertHasNoActionErrors();

    expect($postalMail->fresh())
        ->is_failed->toBeFalse()
        ->failure_reason->toBeNull();
});

it('saves the failure reason when creating a failed postal mail', function () {
    $player = Player::factory()->create();
    $user = User::factory()->create();

    Livewire::actingAs($user)->test(ShowPlayer::class, ['player' => $player])
        ->callTableAction('createPostalMail', data: [
            'fee_material_id' => FeeMaterial::factory()->create()->id,
            'date_sent' => now()->subWeek(),
            'is_failed' => true,
            'failure_reason' => FailureReason::NotAuthentic->value,
        ])
        ->assertHasNoTableActionErrors();

    expect($user->postalMails()->sole()->failure_reason)->toBe(FailureReason::NotAuthentic);
});

it('shows the failure reason in the postal mail table', function () {
    $player = Player::factory()->create();
    $postalMail = PostalMail::factory()->failed()->create([
        'signer_id' => $player->signer->id,
        'failure_reason' => FailureReason::ReturnedUnsigned,
    ]);

    Livewire::actingAs($postalMail->user)->test(ShowPlayer::class, ['player' => $player])
        ->assertSee('Returned unsigned');
});

it('edits a send that was failed before reasons existed without asking for one', function () {
    $player = Player::factory()->create();
    $postalMail = PostalMail::factory()->failed()->create([
        'signer_id' => $player->signer->id,
        'failure_reason' => null,
    ]);

    Livewire::actingAs($postalMail->user)->test(ShowPlayer::class, ['player' => $player])
        ->callAction(TestAction::make('edit')->table($postalMail), [
            'comment' => 'Fixed a typo',
        ])
        ->assertHasNoActionErrors();

    expect($postalMail->fresh())
        ->comment->toBe('Fixed a typo')
        ->is_failed->toBeTrue()
        ->failure_reason->toBeNull();
});

it('clears the return date when a send is marked as never came back', function () {
    $player = Player::factory()->create();
    $postalMail = PostalMail::factory()->returned()->create(['signer_id' => $player->signer->id]);

    Livewire::actingAs($postalMail->user)->test(ShowPlayer::class, ['player' => $player])
        ->callAction(TestAction::make('edit')->table($postalMail), [
            'is_failed' => true,
            'failure_reason' => FailureReason::NeverReturned->value,
        ])
        ->assertHasNoActionErrors();

    expect($postalMail->fresh())
        ->failure_reason->toBe(FailureReason::NeverReturned)
        ->returned_date->toBeNull();
});

test('it can add an email for autograph requests instead of a mailing address', function () {
    $user = User::factory()->isSuperAdmin()->create();
    $player = Player::factory()->create();

    Livewire::actingAs($user)->test(ShowPlayer::class, ['player' => $player])
        ->callAction('createAddress', data: [
            'type' => AddressType::Email->value,
            'email' => 'fanmail@example.com',
        ])
        ->assertHasNoActionErrors();

    $address = Address::sole();

    $this->travel(1)->seconds();

    expect($address->type)->toBe(AddressType::Email)
        ->and($address->email)->toBe('fanmail@example.com')
        ->and($address->address_1)->toBeNull()
        ->and($player->emailAddress()?->is($address))->toBeTrue()
        ->and($player->address())->toBeNull();
});

test('a mailing address still requires the mailing fields', function () {
    $user = User::factory()->isSuperAdmin()->create();
    $player = Player::factory()->create();

    Livewire::actingAs($user)->test(ShowPlayer::class, ['player' => $player])
        ->callAction('createAddress', data: [
            'type' => AddressType::Mail->value,
        ])
        ->assertHasActionErrors([
            'address_1' => 'required',
            'city' => 'required',
            'state' => 'required',
            'postal_code' => 'required',
        ]);
});

test('an email contact requires a valid email', function () {
    $user = User::factory()->isSuperAdmin()->create();
    $player = Player::factory()->create();

    Livewire::actingAs($user)->test(ShowPlayer::class, ['player' => $player])
        ->callAction('createAddress', data: [
            'type' => AddressType::Email->value,
            'email' => 'not-an-email',
        ])
        ->assertHasActionErrors(['email' => 'email']);
});

test('the player page shows both the mailing address and the email contact', function () {
    $user = User::factory()->create();
    $player = Player::factory()->published()->create();
    Address::factory()->published()->create(['signer_id' => $player->signer->id, 'address_1' => '123 Main St']);
    Address::factory()->published()->email()->create(['signer_id' => $player->signer->id, 'email' => 'fanmail@example.com']);

    $this->actingAs($user)
        ->get(route('players.show', $player->slug))
        ->assertSee('123 Main St')
        ->assertSee('fanmail@example.com')
        ->assertSee('mailto:fanmail@example.com', false);
});

test('guests are told a player takes email requests without seeing the email', function () {
    $player = Player::factory()->published()->create();
    Address::factory()->published()->email()->create(['signer_id' => $player->signer->id, 'email' => 'fanmail@example.com']);

    $this->get(route('players.show', $player->slug))
        ->assertSee('This player takes email requests')
        ->assertDontSee('fanmail@example.com');
});

test('the email contact is hidden for deceased players', function () {
    $user = User::factory()->create();
    $player = Player::factory()->published()->create(['deceased_at' => now()->subYear()]);
    Address::factory()->published()->email()->create(['signer_id' => $player->signer->id, 'email' => 'fanmail@example.com']);

    $this->actingAs($user)
        ->get(route('players.show', $player->slug))
        ->assertDontSee('fanmail@example.com');
});
