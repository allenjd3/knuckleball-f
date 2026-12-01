<?php

use App\Enums\PackVisibility;
use App\Models\CardSet;
use App\Models\Pack;
use App\Models\PackItem;
use App\Models\Player;
use App\Models\SetChecklistItem;
use App\Models\User;
use App\Models\UserCard;
use App\Services\SetProgressService;
use Laravel\Sanctum\Sanctum;

test('set progress segments signed, in transit and owned slots', function () {
    $user = User::factory()->create();
    $set = CardSet::factory()->create(['total_card_count' => 10]);
    foreach (['1', '2', '3', '4'] as $number) {
        SetChecklistItem::factory()->for($set, 'cardSet')->create(['card_number' => $number]);
    }
    UserCard::factory()->for($user)->signed()->create(['card_set_id' => $set->id, 'card_number' => '1']);
    UserCard::factory()->for($user)->unsigned()->create(['card_set_id' => $set->id, 'card_number' => '1']);
    UserCard::factory()->for($user)->sent()->create(['card_set_id' => $set->id, 'card_number' => '2']);
    UserCard::factory()->for($user)->unsigned()->create(['card_set_id' => $set->id, 'card_number' => '3']);
    UserCard::factory()->sent()->create(['card_set_id' => $set->id, 'card_number' => '4']);

    $progress = app(SetProgressService::class)->progressFor($user, $set);

    expect($progress->toArray())->toMatchArray([
        'total' => 10, 'signed' => 1, 'in_transit' => 1, 'owned' => 1, 'missing' => 7, 'completion_percentage' => 10,
    ])->and(collect($progress->slots)->pluck('status', 'card_number')->all())
        ->toBe(['1' => 'signed', '2' => 'in_transit', '3' => 'owned', '4' => 'missing']);
});

test('members can browse, track and view set progress', function () {
    $user = User::factory()->create();
    $catalog = CardSet::factory()->catalog()->private()->create(['name' => 'Donruss Baseball']);
    CardSet::factory()->private()->create();

    Sanctum::actingAs($user);

    $this->getJson(route('api.v1.sets.index'))
        ->assertSuccessful()->assertJsonCount(1, 'data')->assertJsonPath('data.0.id', $catalog->id);

    $this->postJson(route('api.v1.sets.track', $catalog), ['goal_type' => 'base_collection'])
        ->assertCreated()->assertJsonPath('data.goal_type', 'base_collection');

    $this->getJson(route('api.v1.sets.index', ['mine' => 1]))
        ->assertJsonPath('data.0.id', $catalog->id)
        ->assertJsonPath('data.0.progress.total', 0);

    $this->getJson(route('api.v1.sets.show', $catalog))
        ->assertSuccessful()->assertJsonPath('data.tracking.goal_type', 'base_collection');

    $this->deleteJson(route('api.v1.sets.untrack', $catalog))->assertNoContent();
    expect($user->trackedSets()->count())->toBe(0);
});

test('members cannot track or view another member\'s private set', function () {
    $set = CardSet::factory()->private()->create();

    Sanctum::actingAs(User::factory()->create());

    $this->getJson(route('api.v1.sets.show', $set))->assertForbidden();
    $this->postJson(route('api.v1.sets.track', $set))->assertForbidden();
});

test('duplicating a set clones its checklist into a private set I own', function () {
    $user = User::factory()->create();
    $set = CardSet::factory()->create(['name' => '1989 Donruss', 'total_card_count' => 660]);
    SetChecklistItem::factory()->count(3)->for($set, 'cardSet')->create();

    Sanctum::actingAs($user);

    $response = $this->postJson(route('api.v1.sets.duplicate', $set))
        ->assertCreated()
        ->assertJsonPath('data.name', '1989 Donruss (Copy)')
        ->assertJsonPath('data.checklist_items_count', 3);

    $copy = CardSet::find($response->json('data.id'));
    expect($copy->user_id)->toBe($user->id)
        ->and($copy->is_public)->toBeFalse()
        ->and($user->trackedSets()->where('card_set_id', $copy->id)->exists())->toBeTrue();
});

test('checklist contributions respect the set setting', function () {
    $contributor = User::factory()->create();
    $closed = CardSet::factory()->create(['allow_public_contributions' => false]);
    $open = CardSet::factory()->create(['allow_public_contributions' => true]);

    Sanctum::actingAs($contributor);

    $this->postJson(route('api.v1.sets.checklist-items.store', $closed), ['card_number' => '1', 'player_name' => 'A'])
        ->assertForbidden();

    $this->postJson(route('api.v1.sets.checklist-items.store', $open), ['card_number' => '1', 'player_name' => 'A'])
        ->assertCreated()->assertJsonPath('data.player_name', 'A');

    $this->postJson(route('api.v1.sets.checklist-items.store', $open), ['card_number' => '1', 'player_name' => 'B'])
        ->assertJsonValidationErrors(['card_number' => 'already on the checklist']);
});

test('public packs can be copied to my profile', function () {
    $user = User::factory()->create();
    $pack = Pack::factory()->create(['name' => 'Fastest Spring Training Signers']);
    $player = Player::factory()->create();
    $pack->players()->attach($player->id, ['note' => 'Signs in ~2 weeks']);
    PackItem::create(['card_pack_id' => $pack->id, 'player_id' => $player->id, 'card_number' => '12', 'added_by_user_id' => $pack->user_id]);

    Sanctum::actingAs($user);

    $response = $this->postJson(route('api.v1.packs.copy', $pack))
        ->assertCreated()
        ->assertJsonPath('data.title', 'Fastest Spring Training Signers')
        ->assertJsonPath('data.visibility', 'private')
        ->assertJsonPath('data.copied_from_pack_id', $pack->id)
        ->assertJsonPath('data.players_count', 1)
        ->assertJsonPath('data.items_count', 1);

    $copy = Pack::find($response->json('data.id'));
    expect($copy->user_id)->toBe($user->id)
        ->and($copy->players->first()->pivot->note)->toBe('Signs in ~2 weeks');
});

test('private packs cannot be copied or viewed by others', function () {
    $pack = Pack::factory()->private()->create();

    Sanctum::actingAs(User::factory()->create());

    $this->postJson(route('api.v1.packs.copy', $pack))->assertForbidden();
    $this->getJson(route('api.v1.packs.show', $pack))->assertNotFound();
});

test('community members can add targets to collaborative packs only', function () {
    $member = User::factory()->create();
    $player = Player::factory()->create();
    $collaborative = Pack::factory()->collaborative()->create();
    $public = Pack::factory()->create();

    Sanctum::actingAs($member);

    $this->postJson(route('api.v1.packs.items.store', $public), ['player_id' => $player->id])->assertForbidden();

    $this->postJson(route('api.v1.packs.items.store', $collaborative), ['player_id' => $player->id, 'notes' => 'Great signer'])
        ->assertCreated()->assertJsonPath('data.added_by.id', $member->id);

    expect($collaborative->players()->whereKey($player->id)->exists())->toBeTrue();
});

test('pack listing scopes to mine or community browse', function () {
    $user = User::factory()->create();
    $mine = Pack::factory()->private()->for($user)->create();
    $public = Pack::factory()->create();
    Pack::factory()->private()->create();

    Sanctum::actingAs($user);

    $this->getJson(route('api.v1.packs.index'))->assertJsonCount(1, 'data')->assertJsonPath('data.0.id', $mine->id);
    $this->getJson(route('api.v1.packs.index', ['scope' => 'browse']))->assertJsonCount(1, 'data')->assertJsonPath('data.0.id', $public->id);
});

test('pack visibility keeps the legacy is_public flag in sync', function () {
    $pack = Pack::factory()->collaborative()->create();
    expect($pack->is_public)->toBeTrue();

    $pack->update(['visibility' => PackVisibility::Private]);
    expect($pack->fresh()->is_public)->toBeFalse();

    $pack->update(['is_public' => true]);
    expect($pack->fresh()->visibility)->toBe(PackVisibility::Public);
});
