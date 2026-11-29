<?php

use App\Enums\TtmStatus;
use App\Models\CardSet;
use App\Models\Player;
use App\Models\User;
use App\Models\UserCard;
use App\Services\CollectionCsvExporter;
use Laravel\Sanctum\Sanctum;

test('members can filter their collection', function () {
    $user = User::factory()->create();
    $set = CardSet::factory()->create();
    $signed = UserCard::factory()->for($user)->signed()->create(['card_set_id' => $set->id, 'storage_location' => 'Box 1']);
    $forSale = UserCard::factory()->for($user)->forSale()->create(['storage_location' => 'Box 2']);
    UserCard::factory()->create();

    Sanctum::actingAs($user);

    $this->getJson(route('api.v1.collection.index'))
        ->assertSuccessful()
        ->assertJsonCount(2, 'data')
        ->assertJsonPath('meta.storage_locations', ['Box 1', 'Box 2']);

    $this->getJson(route('api.v1.collection.index', ['ttm_status' => 'signed']))
        ->assertJsonCount(1, 'data')->assertJsonPath('data.0.id', $signed->id);

    $this->getJson(route('api.v1.collection.index', ['card_set_id' => $set->id]))
        ->assertJsonCount(1, 'data')->assertJsonPath('data.0.id', $signed->id);

    $this->getJson(route('api.v1.collection.index', ['storage_location' => 'Box 2']))
        ->assertJsonCount(1, 'data')->assertJsonPath('data.0.id', $forSale->id);

    $this->getJson(route('api.v1.collection.index', ['is_for_sale_or_trade' => 1]))
        ->assertJsonCount(1, 'data')->assertJsonPath('data.0.id', $forSale->id);
});

test('members can manually add a card which slots into its set', function () {
    $user = User::factory()->create();
    $player = Player::factory()->create(['name' => 'Cal Ripken Jr.']);
    $set = CardSet::factory()->create(['allow_public_contributions' => true]);

    Sanctum::actingAs($user);

    $this->postJson(route('api.v1.collection.store'), [
        'player_name' => 'cal ripken jr.',
        'card_set_id' => $set->id,
        'card_number' => '51',
        'ttm_status' => 'sent',
        'storage_location' => 'Binder A',
    ])->assertCreated()
        ->assertJsonPath('data.player.id', $player->id)
        ->assertJsonPath('data.ttm_status', 'sent');

    $card = UserCard::sole();
    expect($card->sent_at)->not->toBeNull()
        ->and($set->checklistItems()->sole()->card_number)->toBe('51')
        ->and($user->trackedSets()->where('card_set_id', $set->id)->exists())->toBeTrue();
});

test('adding a card to a closed set does not edit its checklist', function () {
    $user = User::factory()->create();
    $set = CardSet::factory()->create(['allow_public_contributions' => false]);

    Sanctum::actingAs($user);

    $this->postJson(route('api.v1.collection.store'), ['player_name' => 'Someone', 'card_set_id' => $set->id, 'card_number' => '1'])
        ->assertCreated();

    expect($set->checklistItems()->count())->toBe(0);
});

test('members can move a card through the TTM lifecycle and flag it for trade', function () {
    $user = User::factory()->create();
    $card = UserCard::factory()->for($user)->unsigned()->create();

    Sanctum::actingAs($user);

    $this->patchJson(route('api.v1.collection.update', $card), ['ttm_status' => 'sent'])
        ->assertSuccessful()->assertJsonPath('data.ttm_status', 'sent');
    expect($card->fresh()->sent_at)->not->toBeNull();

    $this->patchJson(route('api.v1.collection.update', $card), [
        'ttm_status' => 'signed',
        'is_for_sale_or_trade' => true,
        'asking_price' => 25,
        'trade_sale_note' => 'Trade for Orioles',
    ])->assertSuccessful()
        ->assertJsonPath('data.ttm_status_label', 'Autographed')
        ->assertJsonPath('data.asking_price', 25);

    expect($card->fresh())
        ->ttm_status->toBe(TtmStatus::Signed)
        ->returned_at->not->toBeNull()
        ->is_for_sale_or_trade->toBeTrue();
});

test('members cannot view, edit or delete another member\'s card', function () {
    $card = UserCard::factory()->create();

    Sanctum::actingAs(User::factory()->create());

    $this->getJson(route('api.v1.collection.show', $card))->assertForbidden();
    $this->patchJson(route('api.v1.collection.update', $card), ['ttm_status' => 'signed'])->assertForbidden();
    $this->deleteJson(route('api.v1.collection.destroy', $card))->assertForbidden();

    expect($card->fresh())->not->toBeNull();
});

test('members can delete their own card', function () {
    $user = User::factory()->create();
    $card = UserCard::factory()->for($user)->create();

    Sanctum::actingAs($user);

    $this->deleteJson(route('api.v1.collection.destroy', $card))->assertNoContent();
    expect(UserCard::count())->toBe(0);
});

test('the collection exports as CSV with only the member\'s cards', function () {
    $user = User::factory()->create();
    $set = CardSet::factory()->create(['year' => 1989, 'manufacturer' => 'Donruss', 'name' => 'Baseball']);
    $player = Player::factory()->create(['name' => 'Ken Griffey Jr.']);
    UserCard::factory()->for($user)->signed()->forSale(12.5)->create([
        'player_id' => $player->id, 'card_set_id' => $set->id, 'card_number' => '33', 'storage_location' => 'Box 2, Row 1',
    ]);
    UserCard::factory()->for($user)->create(['player_id' => null, 'player_name_raw' => '=HYPERLINK("bad")']);
    UserCard::factory()->create(['player_name_raw' => 'Not Mine']);

    Sanctum::actingAs($user);

    $response = $this->get(route('api.v1.collection.export'));

    $response->assertSuccessful()->assertHeader('content-type', 'text/csv; charset=UTF-8');
    expect($response->headers->get('content-disposition'))->toContain('knuckleball-collection-' . $user->handle);

    $rows = array_map('str_getcsv', array_filter(explode("\n", $response->streamedContent())));

    expect($rows)->toHaveCount(3)
        ->and($rows[0])->toBe(CollectionCsvExporter::HEADERS)
        ->and(array_slice($rows[1], 0, 11))->toBe([
            'Ken Griffey Jr.', '1989', 'Donruss', 'Baseball', '33', 'Base', '', 'Autographed', 'Box 2, Row 1', 'Yes', '12.50',
        ])
        ->and($rows[2][0])->toBe("'=HYPERLINK(\"bad\")")
        ->and($response->streamedContent())->not->toContain('Not Mine');
});

test('the CSV export requires authentication', function () {
    $this->getJson(route('api.v1.collection.export'))->assertUnauthorized();
});

test('cards cannot be attached to another member\'s private set', function () {
    $user = User::factory()->create();
    $privateSet = CardSet::factory()->private()->create();
    $card = UserCard::factory()->for($user)->create();

    Sanctum::actingAs($user);

    $this->postJson(route('api.v1.collection.store'), ['player_name' => 'Someone', 'card_set_id' => $privateSet->id])->assertForbidden();
    $this->patchJson(route('api.v1.collection.update', $card), ['card_set_id' => $privateSet->id])->assertForbidden();

    expect($user->trackedSets()->count())->toBe(0)->and($card->fresh()->card_set_id)->toBeNull();
});
