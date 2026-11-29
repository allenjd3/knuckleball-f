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

test('owners can advance status, flag for trade and feature cards', function () {
    $user = User::factory()->create();
    $card = UserCard::factory()->for($user)->unsigned()->create();

    $component = Livewire::actingAs($user)->test(UserProfile::class, ['user' => $user->slug]);

    $component->call('advanceCardStatus', $card->id);
    expect($card->fresh()->ttm_status)->toBe(TtmStatus::Sent);

    $component->call('advanceCardStatus', $card->id);
    expect($card->fresh()->ttm_status)->toBe(TtmStatus::Signed);

    $component->call('toggleForSale', $card->id)->call('toggleFeatured', $card->id);
    expect($card->fresh())->is_for_sale_or_trade->toBeTrue()->is_featured->toBeTrue()
        ->and($component->get('featuredCards')->pluck('id')->all())->toBe([$card->id]);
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
        ->assertSee('Copy Pack to My Profile')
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
