<?php

use App\Enums\SetEntryStatus;
use App\Livewire\ShowSet;
use App\Models\CardSet;
use App\Models\Player;
use App\Models\SetChecklistItem;
use App\Models\User;
use App\Models\UserCard;
use Laravel\Sanctum\Sanctum;
use Livewire\Livewire;

beforeEach(function () {
    $this->owner = User::factory()->create();
    $this->set = CardSet::create(['user_id' => $this->owner->id, 'name' => 'Donruss Run', 'year' => 1989, 'is_public' => true]);
    $player = Player::factory()->published()->create();
    $this->set->entries()->create(['player_id' => $player->id, 'card_number' => '1', 'status' => 'have_it_signed', 'date_signed' => '2026-01-01', 'notes' => 'Mine']);
    $this->set->entries()->create(['player_id' => $player->id, 'card_number' => '2', 'status' => 'need_it']);
});

test('another member duplicates a blank copy of the checklist', function () {
    $member = User::factory()->create();

    Livewire::actingAs($member)->test(ShowSet::class, ['set' => $this->set])
        ->assertActionVisible('duplicateSet')
        ->callAction('duplicateSet', ['keep_progress' => true]);

    $copy = CardSet::where('user_id', $member->id)->sole();
    expect($copy->name)->toBe('Donruss Run (Copy)')
        ->and($copy->is_public)->toBeFalse()
        ->and($copy->entries()->count())->toBe(2)
        ->and($copy->entries()->where('status', SetEntryStatus::HaveItSigned->value)->count())->toBe(0)
        ->and($copy->entries()->whereNotNull('notes')->count())->toBe(0)
        ->and($copy->completionPercentage())->toBe(0);
});

test('the owner can choose a blank copy or keep their progress', function () {
    $component = Livewire::actingAs($this->owner)->test(ShowSet::class, ['set' => $this->set]);

    $component->callAction('duplicateSet', ['keep_progress' => false]);
    $component->callAction('duplicateSet', ['keep_progress' => true]);

    [$blank, $kept] = CardSet::where('name', 'Donruss Run (Copy)')->orderBy('id')->get();
    expect($blank->completionPercentage())->toBe(0)
        ->and($kept->completionPercentage())->toBe(50)
        ->and($kept->entries()->whereNotNull('notes')->count())->toBe(1);
});

test('private sets cannot be duplicated by others and guests see no button', function () {
    $this->set->update(['is_public' => false]);

    Livewire::actingAs(User::factory()->create())->test(ShowSet::class, ['set' => $this->set])->assertForbidden();

    $this->set->update(['is_public' => true]);
    auth()->logout();
    Livewire::test(ShowSet::class, ['set' => $this->set])->assertActionHidden('duplicateSet');
});

test('the app copy of a catalog checklist starts blank', function () {
    $catalog = CardSet::factory()->create(['external_set_id' => 'kb:1985-topps']);
    SetChecklistItem::factory()->count(2)->for($catalog, 'cardSet')->create();
    UserCard::factory()->for($this->owner)->signed()->create(['card_set_id' => $catalog->id]);
    Sanctum::actingAs($this->owner);

    $id = $this->postJson(route('api.v1.sets.duplicate', $catalog), ['keep_progress' => true])->assertCreated()->json('data.id');

    expect(UserCard::where('card_set_id', $id)->count())->toBe(0)
        ->and(SetChecklistItem::where('card_set_id', $id)->count())->toBe(2);
});
