<?php

use App\Enums\CollectionItemType;
use App\Livewire\AddCollectionItem;
use App\Livewire\FeedComposer;
use App\Livewire\UserProfile;
use App\Models\CardSet;
use App\Models\PostalMail;
use App\Models\User;
use App\Models\UserCard;
use App\Services\SetProgressService;
use Laravel\Sanctum\Sanctum;
use Livewire\Livewire;

it('sends guests to log in and members to their own collection', function () {
    $this->get(route('collection.index'))->assertRedirect(route('login'));

    $user = User::factory()->create();

    $this->actingAs($user)
        ->get(route('collection.index', ['view' => 'sets']))
        ->assertRedirect(route('users.profile', ['user' => $user, 'tab' => 'collection', 'view' => 'sets']));
});

it('marks the collection as the active page in the navigation', function () {
    $user = User::factory()->create();

    $this->actingAs($user)->get(route('users.profile', ['user' => $user, 'tab' => 'collection']))->assertSuccessful()->assertSee('Add Item');
});

it('adds a trading card from the web', function () {
    $user = User::factory()->create();

    Livewire::actingAs($user)->test(AddCollectionItem::class)
        ->callAction('addItem', ['item_type' => 'card', 'player_name' => 'Mark Grace', 'year' => 1989, 'brand' => 'Donruss', 'set_name' => 'Diamond Kings', 'card_number' => '17', 'ttm_status' => 'signed', 'story_note' => 'Pulled from a wax pack'])
        ->assertHasNoActionErrors();

    expect($user->userCards()->sole())
        ->item_type->toBe(CollectionItemType::Card)
        ->story_note->toBe('Pulled from a wax pack')
        ->is_custom_private->toBeFalse()
        ->card_set_id->not->toBeNull();
});

it('adds other item types without touching the card catalog', function (string $type) {
    $user = User::factory()->create();

    Livewire::actingAs($user)->test(AddCollectionItem::class)
        ->callAction('addItem', ['item_type' => $type, 'player_name' => 'Springfield PD', 'ttm_status' => 'signed', 'is_custom_private' => true])
        ->assertHasNoActionErrors();

    expect($user->userCards()->sole())
        ->item_type->value->toBe($type)
        ->is_custom_private->toBeTrue()
        ->card_set_id->toBeNull()
        ->player_id->toBeNull()
        ->and(CardSet::count())->toBe(0);
})->with(['business_card', 'index_card', 'patch', 'other']);

it('filters the collection by item type', function (string $filter, array $expected) {
    $user = User::factory()->create();
    foreach (CollectionItemType::cases() as $type) {
        UserCard::factory()->for($user)->create(['item_type' => $type]);
    }

    $cards = Livewire::actingAs($user)->test(UserProfile::class, ['user' => $user->slug])->call('setItemFilter', $filter)->get('collectionCards');

    expect(collect($cards->items())->pluck('item_type.value')->sort()->values()->all())->toBe($expected);
})->with([
    'all' => ['all', ['business_card', 'card', 'index_card', 'other', 'patch']],
    'trading cards' => ['card', ['card']],
    'business cards' => ['business_card', ['business_card']],
    'patches and other' => ['patch_other', ['other', 'patch']],
    'unknown' => ['nope', ['business_card', 'card', 'index_card', 'other', 'patch']],
]);

it('shows private items to their owner only and never lists them', function () {
    $owner = User::factory()->create();
    $card = UserCard::factory()->for($owner)->create(['item_type' => 'patch', 'player_name_raw' => 'Hidden Patch', 'player_id' => null, 'is_custom_private' => true, 'is_for_sale_or_trade' => true]);

    expect($card->fresh()->is_for_sale_or_trade)->toBeFalse();

    Livewire::actingAs($owner)->test(UserProfile::class, ['user' => $owner->slug])->assertSee('Hidden Patch');
    Livewire::actingAs(User::factory()->create())->test(UserProfile::class, ['user' => $owner->slug])->assertDontSee('Hidden Patch');
});

it('counts only trading cards toward sets', function () {
    $user = User::factory()->create();
    $set = CardSet::factory()->create(['total_card_count' => 2]);
    UserCard::factory()->for($user)->signed()->create(['card_set_id' => $set->id, 'card_number' => '1']);
    $patch = UserCard::factory()->for($user)->signed()->create(['item_type' => 'patch', 'card_set_id' => $set->id, 'card_number' => '2']);

    expect($patch->fresh()->card_set_id)->toBeNull()
        ->and(app(SetProgressService::class)->progressFor($user, $set)->signed)->toBe(1);
});

it('lets only the owner edit a story or remove an item', function () {
    $card = UserCard::factory()->create();
    $other = User::factory()->create();

    Livewire::actingAs($card->user)->test(UserProfile::class, ['user' => $card->user->slug])
        ->callAction('editStory', ['story_note' => 'Flea market find'], ['card' => $card->id])
        ->assertHasNoActionErrors();
    expect($card->fresh()->story_note)->toBe('Flea market find');

    Livewire::actingAs($other)->test(UserProfile::class, ['user' => $card->user->slug])
        ->call('mountAction', 'deleteItem', ['card' => $card->id])
        ->call('callMountedAction')
        ->assertForbidden();
    expect($card->fresh())->not->toBeNull();

    Livewire::actingAs($card->user)->test(UserProfile::class, ['user' => $card->user->slug])
        ->callAction('deleteItem', arguments: ['card' => $card->id]);
    expect($card->fresh())->toBeNull();
});

it('saves a story when a pending send is marked returned', function () {
    $mail = PostalMail::factory()->unReturned()->create();

    Livewire::actingAs($mail->user)->test(FeedComposer::class)
        ->callAction('logReturn', ['postal_mail_id' => $mail->id, 'returned_date' => now()->toDateString(), 'story_note' => 'He wrote back'])
        ->assertHasNoActionErrors();

    expect($mail->fresh()->story_note)->toBe('He wrote back');
    $this->get(route('returns.show', $mail))->assertSee('He wrote back');
});

it('accepts item types and stories through the app api', function () {
    $user = User::factory()->create();
    Sanctum::actingAs($user, ['*']);

    $this->postJson('/api/v1/collection', ['player_name' => 'Coach Miller', 'item_type' => 'business_card', 'story_note' => 'From the sideline'])
        ->assertCreated()
        ->assertJsonPath('data.item_type', 'business_card')
        ->assertJsonPath('data.story_note', 'From the sideline')
        ->assertJsonPath('data.is_custom_private', true);

    $this->postJson('/api/v1/collection', ['player_name' => 'X', 'item_type' => 'nope'])->assertUnprocessable();
});
