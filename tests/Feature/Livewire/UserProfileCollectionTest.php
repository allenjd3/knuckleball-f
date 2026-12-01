<?php

use App\Enums\TtmStatus;
use App\Livewire\UserProfile;
use App\Models\CardSet;
use App\Models\Pack;
use App\Models\Player;
use App\Models\PostalMail;
use App\Models\SetChecklistItem;
use App\Models\User;
use App\Models\UserCard;
use App\Models\UserTrackedSet;
use Filament\Actions\Testing\TestAction;
use Livewire\Livewire;

test('the profile shows the activity feed in its own tab alongside the Knuckleball tabs', function () {
    $user = User::factory()->create();

    $this->get(route('users.profile', $user))
        ->assertOk()
        ->assertSeeInOrder(['Activity', 'Sent Mail', 'Returns', 'Stats', 'My Collection', 'My Packs']);

    Livewire::test(UserProfile::class, ['user' => $user->slug])
        ->assertSet('tab', 'activity')
        ->assertSeeHtml("x-show=\"tab === 'activity'\"")
        ->assertDontSee('Recent Activity');
});

test('an unknown tab falls back to the activity feed', function () {
    $user = User::factory()->create();

    Livewire::withQueryParams(['tab' => 'bogus'])
        ->test(UserProfile::class, ['user' => $user->slug])
        ->assertSet('tab', 'activity');
});

test('sent mail and returns are split into their own tabs', function () {
    $user = User::factory()->create();
    $pendingPlayer = Player::factory()->create(['name' => 'Pending Pete']);
    $returnedPlayer = Player::factory()->create(['name' => 'Returned Ray']);
    PostalMail::factory()->for($user)->unReturned()->create(['signer_id' => $pendingPlayer->signer->id]);
    PostalMail::factory()->for($user)->returned()->create(['signer_id' => $returnedPlayer->signer->id]);

    $component = Livewire::test(UserProfile::class, ['user' => $user->slug]);

    expect($component->get('sentMail')->pluck('signer.signable.name')->all())->toBe(['Pending Pete'])
        ->and($component->get('returnedMail')->pluck('signer.signable.name')->all())->toBe(['Returned Ray']);
});

test('the collection tab summarizes cards and sets', function () {
    $user = User::factory()->create();
    $set = CardSet::factory()->create(['total_card_count' => 4]);
    SetChecklistItem::factory()->count(4)->sequence(['card_number' => '1'], ['card_number' => '2'], ['card_number' => '3'], ['card_number' => '4'])
        ->for($set, 'cardSet')->create();
    UserTrackedSet::create(['user_id' => $user->id, 'card_set_id' => $set->id]);
    UserCard::factory()->for($user)->signed()->create(['card_set_id' => $set->id, 'card_number' => '1']);
    UserCard::factory()->for($user)->signed()->create(['card_set_id' => $set->id, 'card_number' => '2']);
    UserCard::factory()->for($user)->unsigned()->count(3)->create();

    $summary = Livewire::test(UserProfile::class, ['user' => $user->slug])->get('collectionSummary');

    expect($summary)->toBe(['signed' => 2, 'sets_in_progress' => 1, 'ready_to_mail' => 3, 'completion' => 50]);
});

test('collection cards can be filtered by status, sale flag and storage location', function () {
    $user = User::factory()->create();
    $signed = UserCard::factory()->for($user)->signed()->create(['storage_location' => 'Box 1']);
    $forSale = UserCard::factory()->for($user)->forSale()->create(['storage_location' => 'Box 2']);

    $component = Livewire::actingAs($user)->test(UserProfile::class, ['user' => $user->slug, 'tab' => 'collection']);

    expect($component->get('collectionCards')->pluck('id')->all())->toEqualCanonicalizing([$signed->id, $forSale->id]);

    $component->set('cardFilter', 'signed');
    expect($component->get('collectionCards')->pluck('id')->all())->toBe([$signed->id]);

    $component->set('cardFilter', 'for_sale');
    expect($component->get('collectionCards')->pluck('id')->all())->toBe([$forSale->id]);

    $component->set('cardFilter', 'all')->set('storageFilter', 'Box 1');
    expect($component->get('collectionCards')->pluck('id')->all())->toBe([$signed->id])
        ->and($component->get('storageLocations')->all())->toBe(['Box 1', 'Box 2']);
});

test('visitors do not see storage locations or the CSV export', function () {
    $owner = User::factory()->create();
    UserCard::factory()->for($owner)->create(['storage_location' => 'Secret Shoebox']);

    Livewire::actingAs(User::factory()->create())
        ->test(UserProfile::class, ['user' => $owner->slug, 'tab' => 'collection'])
        ->assertDontSee('Secret Shoebox')
        ->assertDontSee('Export CSV');

    Livewire::actingAs($owner)
        ->test(UserProfile::class, ['user' => $owner->slug, 'tab' => 'collection'])
        ->assertSee('Secret Shoebox')
        ->assertSee('Export CSV');
});

test('owners can advance a card through the TTM statuses', function () {
    $user = User::factory()->create();
    $card = UserCard::factory()->for($user)->unsigned()->create();

    $component = Livewire::actingAs($user)->test(UserProfile::class, ['user' => $user->slug]);

    $component->call('advanceCardStatus', $card->id);
    expect($card->fresh()->ttm_status)->toBe(TtmStatus::Sent);

    $component->call('advanceCardStatus', $card->id);
    expect($card->fresh()->ttm_status)->toBe(TtmStatus::Signed);

    expect($card->fresh()->returned_at)->not->toBeNull();
});

test('visitors cannot change someone else\'s cards', function () {
    $card = UserCard::factory()->unsigned()->create();

    Livewire::actingAs(User::factory()->create())
        ->test(UserProfile::class, ['user' => $card->user->slug])
        ->call('advanceCardStatus', $card->id)
        ->assertForbidden();

    expect($card->fresh()->ttm_status)->toBe(TtmStatus::Unsigned);
});

test('the my sets view lights up the checklist grid', function () {
    $user = User::factory()->create();
    $set = CardSet::factory()->create(['name' => 'Baseball', 'year' => 1989, 'manufacturer' => 'Donruss']);
    SetChecklistItem::factory()->for($set, 'cardSet')->create(['card_number' => '33', 'player_name_raw' => 'Ken Griffey Jr.']);
    UserTrackedSet::create(['user_id' => $user->id, 'card_set_id' => $set->id]);
    UserCard::factory()->for($user)->sent()->create(['card_set_id' => $set->id, 'card_number' => '33']);

    Livewire::test(UserProfile::class, ['user' => $user->slug, 'tab' => 'collection'])
        ->set('collectionView', 'sets')
        ->assertSee('1989 Donruss Baseball')
        ->call('toggleSet', $set->id)
        ->assertSeeHtml('bg-amber-400 text-amber-950')
        ->assertSee('#33 Ken Griffey Jr.');
});

test('private tracked sets are hidden from visitors', function () {
    $user = User::factory()->create();
    $set = CardSet::factory()->create();
    UserTrackedSet::create(['user_id' => $user->id, 'card_set_id' => $set->id, 'is_public' => false]);

    expect(Livewire::test(UserProfile::class, ['user' => $user->slug])->get('trackedSets'))->toHaveCount(0)
        ->and(Livewire::actingAs($user)->test(UserProfile::class, ['user' => $user->slug])->get('trackedSets'))->toHaveCount(1);
});

test('visitors can copy a public pack to their profile', function () {
    $owner = User::factory()->create();
    $visitor = User::factory()->create();
    $pack = Pack::factory()->for($owner)->create();
    $pack->players()->attach(Player::factory()->create());

    Livewire::actingAs($visitor)
        ->test(UserProfile::class, ['user' => $owner->slug, 'tab' => 'packs'])
        ->assertSee('Copy to my profile')
        ->call('copyPack', $pack->id)
        ->assertRedirect();

    expect($visitor->packs()->sole())
        ->copied_from_pack_id->toBe($pack->id)
        ->players->toHaveCount(1);
});

test('private packs cannot be copied', function () {
    $pack = Pack::factory()->private()->create();

    Livewire::actingAs(User::factory()->create())
        ->test(UserProfile::class, ['user' => $pack->user->slug])
        ->call('copyPack', $pack->id)
        ->assertForbidden();
});

test('owners can export their collection from the web', function () {
    $user = User::factory()->create();
    UserCard::factory()->for($user)->create(['player_id' => null, 'player_name_raw' => 'Cal Ripken Jr.']);

    $response = $this->actingAs($user)->get(route('collection.export'));

    $response->assertOk();
    expect($response->streamedContent())->toContain('Cal Ripken Jr.');

    auth()->logout();
    $this->get(route('collection.export'))->assertRedirect();
});

test('the short /u/{handle} url redirects to the profile', function () {
    $user = User::factory()->create();

    $this->get(route('users.handle', $user->handle))->assertRedirect(route('users.profile', $user));
});

test('catalog sets discovered by scanning are not listed as personal set trackers', function () {
    $user = User::factory()->create();
    $personal = CardSet::factory()->for($user)->create();
    CardSet::factory()->catalog()->for($user)->create();

    expect(Livewire::test(UserProfile::class, ['user' => $user->slug])->get('sets')->pluck('id')->all())->toBe([$personal->id]);
});

test('owners can list a card for sale with a price and note, then unlist it', function () {
    $user = User::factory()->create();
    $card = UserCard::factory()->for($user)->signed()->create();

    $component = Livewire::actingAs($user)->test(UserProfile::class, ['user' => $user->slug, 'tab' => 'collection']);

    $component->callAction(TestAction::make('listForSale')->arguments(['card' => $card->id]), [
        'is_for_sale_or_trade' => true,
        'asking_price' => 45,
        'trade_sale_note' => 'Open to Orioles trades',
    ])->assertHasNoActionErrors();

    expect($card->fresh())
        ->is_for_sale_or_trade->toBeTrue()
        ->asking_price->toEqual('45.00')
        ->trade_sale_note->toBe('Open to Orioles trades');

    $component->mountAction(TestAction::make('listForSale')->arguments(['card' => $card->id]))
        ->assertActionDataSet(['asking_price' => '45.00', 'trade_sale_note' => 'Open to Orioles trades'])
        ->setActionData(['is_for_sale_or_trade' => false])
        ->callMountedAction()
        ->assertHasNoActionErrors();

    expect($card->fresh())
        ->is_for_sale_or_trade->toBeFalse()
        ->asking_price->toBeNull()
        ->trade_sale_note->toBeNull();
});

test('a blank asking price lists the card as trade only', function () {
    $user = User::factory()->create();
    $card = UserCard::factory()->for($user)->create();

    Livewire::actingAs($user)->test(UserProfile::class, ['user' => $user->slug])
        ->callAction(TestAction::make('listForSale')->arguments(['card' => $card->id]), [
            'is_for_sale_or_trade' => true,
            'asking_price' => null,
            'trade_sale_note' => 'Trade only',
        ])->assertHasNoActionErrors();

    expect($card->fresh())->is_for_sale_or_trade->toBeTrue()->asking_price->toBeNull();
});

test('the asking price must be a valid amount', function () {
    $user = User::factory()->create();
    $card = UserCard::factory()->for($user)->create();

    Livewire::actingAs($user)->test(UserProfile::class, ['user' => $user->slug])
        ->callAction(TestAction::make('listForSale')->arguments(['card' => $card->id]), [
            'is_for_sale_or_trade' => true,
            'asking_price' => -5,
        ])->assertHasActionErrors(['asking_price']);

    expect($card->fresh()->is_for_sale_or_trade)->toBeFalse();
});

test('visitors cannot list someone else\'s card', function () {
    $card = UserCard::factory()->create();

    Livewire::actingAs(User::factory()->create())
        ->test(UserProfile::class, ['user' => $card->user->slug])
        ->callAction(TestAction::make('listForSale')->arguments(['card' => $card->id]), [
            'is_for_sale_or_trade' => true,
            'asking_price' => 1,
        ]);

    expect($card->fresh()->is_for_sale_or_trade)->toBeFalse();
});

test('owners pin favorite returns to the top of their profile', function () {
    $user = User::factory()->create();
    $player = Player::factory()->create(['name' => 'Pinned Pete']);
    $return = PostalMail::factory()->for($user)->returned()->create(['signer_id' => $player->signer->id]);
    $failed = PostalMail::factory()->for($user)->failed()->create();

    $component = Livewire::actingAs($user)->test(UserProfile::class, ['user' => $user->slug, 'tab' => 'returns'])
        ->assertSee('Pin a return')
        ->call('togglePin', $return->id);

    expect($return->fresh()->pinned_at)->not->toBeNull()
        ->and($component->get('pinnedReturns')->pluck('id')->all())->toBe([$return->id]);
    $component->assertSee('Pinned Pete');

    $component->call('togglePin', $failed->id);
    expect($failed->fresh()->pinned_at)->toBeNull();

    $component->call('togglePin', $return->id);
    expect($return->fresh()->pinned_at)->toBeNull();
});

test('pinning is capped and does not touch the feed', function () {
    $user = User::factory()->create();
    $returns = PostalMail::factory()->count(PostalMail::MAX_PINNED + 1)->for($user)->returned()->create();
    $originalUpdatedAt = $returns->first()->updated_at;

    $component = Livewire::actingAs($user)->test(UserProfile::class, ['user' => $user->slug]);
    $returns->each(fn ($mail) => $component->call('togglePin', $mail->id));

    expect($user->postalMails()->whereNotNull('pinned_at')->count())->toBe(PostalMail::MAX_PINNED)
        ->and($returns->last()->fresh()->pinned_at)->toBeNull()
        ->and($returns->first()->fresh()->updated_at->equalTo($originalUpdatedAt))->toBeTrue();
});

test('visitors see pinned returns but cannot pin', function () {
    $owner = User::factory()->create();
    $return = PostalMail::factory()->for($owner)->returned()->create();
    $return->setPinned(true);

    Livewire::actingAs(User::factory()->create())
        ->test(UserProfile::class, ['user' => $owner->slug])
        ->assertSee('Pinned Returns')
        ->assertDontSee('Pin a return')
        ->call('togglePin', $return->id)
        ->assertForbidden();

    Livewire::test(UserProfile::class, ['user' => User::factory()->create()->slug])->assertDontSee('Pinned Returns');
});

test('returns can be searched by player and are counted on the tab', function () {
    $user = User::factory()->create();
    $ripken = Player::factory()->create(['name' => 'Cal Ripken Jr.']);
    $palmer = Player::factory()->create(['name' => 'Jim Palmer']);
    PostalMail::factory()->for($user)->returned()->create(['signer_id' => $ripken->signer->id]);
    PostalMail::factory()->for($user)->returned()->create(['signer_id' => $palmer->signer->id]);
    PostalMail::factory()->for($user)->unReturned()->create(['signer_id' => $palmer->signer->id]);

    $component = Livewire::test(UserProfile::class, ['user' => $user->slug, 'tab' => 'returns']);
    expect($component->get('returnsCount'))->toBe(2)
        ->and($component->get('returnedMail'))->toHaveCount(2);

    $component->set('returnsSearch', 'ripken');
    expect($component->get('returnedMail')->pluck('signer.signable.name')->all())->toBe(['Cal Ripken Jr.']);
});

test('the menu links straight to my returns', function () {
    $user = User::factory()->create();

    $this->actingAs($user)->get(route('users.profile', $user))
        ->assertSee(route('users.profile', ['user' => $user, 'tab' => 'returns']), false);
});
