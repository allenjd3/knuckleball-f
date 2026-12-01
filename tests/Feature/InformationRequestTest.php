<?php

use App\Enums\InformationRequestStatus;
use App\Filament\Resources\InformationRequestResource\Pages\ListInformationRequests;
use App\Livewire\MyRequests;
use App\Livewire\ShowPlayer;
use App\Livewire\ViewPlayers;
use App\Models\Address;
use App\Models\Category;
use App\Models\InformationRequest;
use App\Models\Player;
use App\Models\Team;
use App\Models\User;
use App\Notifications\InformationRequestResolved;
use App\Services\InformationRequestService;
use App\Services\PlayerMergeService;
use Filament\Actions\Testing\TestAction;
use Illuminate\Support\Facades\Http;
use Illuminate\Validation\ValidationException;
use Laravel\Sanctum\Sanctum;
use Livewire\Livewire;

beforeEach(fn () => Http::fake());

function informationRequests(): InformationRequestService
{
    return app(InformationRequestService::class);
}

test('members who want the same address share one request', function () {
    $player = Player::factory()->published()->create();

    foreach (User::factory()->count(2)->create() as $user) {
        informationRequests()->requestAddress($user, $player);
        informationRequests()->requestAddress($user, $player);
    }

    expect(InformationRequest::sole()->supporters()->count())->toBe(2);
});

test('missing player requests combine despite spelling differences and stay apart by category', function () {
    [$baseball, $hockey] = Category::factory()->count(2)->create()->all();

    informationRequests()->requestPlayer(User::factory()->create(), 'José  Ramírez', $baseball);
    informationRequests()->requestPlayer(User::factory()->create(), 'jose ramirez', $baseball);
    informationRequests()->requestPlayer(User::factory()->create(), 'Jose Ramirez', $hockey);

    expect(InformationRequest::withCount('supporters')->orderBy('id')->pluck('supporters_count')->all())->toBe([2, 1]);
});

test('a player who is already listed cannot be requested', function () {
    $category = Category::factory()->create();
    Player::factory()->published()->for(Team::factory()->create(['category_id' => $category->id]))->create(['name' => 'Sid Bream']);

    informationRequests()->requestPlayer(User::factory()->create(), 'sid bream', $category);
})->throws(ValidationException::class, 'already on Knuckleball');

test('addresses cannot be requested for deceased or unpublished players', function (array $state) {
    $player = Player::factory()->published()->create($state);

    informationRequests()->requestAddress(User::factory()->create(), $player);
})->with([
    'deceased' => [['deceased_at' => '2020-01-01']],
    'unpublished' => [['published_at' => null]],
])->throws(ValidationException::class);

test('members have a daily limit that withdrawing does not reset', function () {
    $user = User::factory()->create();

    foreach (Player::factory()->published()->count(InformationRequestService::DAILY_LIMIT)->create() as $player) {
        informationRequests()->withdraw($user, informationRequests()->requestAddress($user, $player));
    }

    expect(fn () => informationRequests()->requestAddress($user, Player::factory()->published()->create()))
        ->toThrow(ValidationException::class, 'requests a day');
});

test('the last member to withdraw removes the request', function () {
    [$first, $second] = User::factory()->count(2)->create()->all();
    $player = Player::factory()->published()->create();
    informationRequests()->requestAddress($first, $player);
    $request = informationRequests()->requestAddress($second, $player);

    informationRequests()->withdraw($first, $request);
    expect($request->fresh()->supporters()->count())->toBe(1);

    informationRequests()->withdraw($second, $request);
    expect($request->fresh())->toBeNull();
});

test('only a published address fulfills the request and notifies everyone who asked', function () {
    $users = User::factory()->count(2)->create();
    $player = Player::factory()->published()->create();
    $users->each(fn (User $user) => informationRequests()->requestAddress($user, $player));
    $request = InformationRequest::sole();

    $address = Address::factory()->create(['signer_id' => $player->signer->id, 'published_at' => null]);
    expect($request->fresh()->isOpen())->toBeTrue();

    $address->update(['published_at' => now()->subMinute()]);

    expect($request->fresh())->status->toBe(InformationRequestStatus::Fulfilled)->open_key->toBeNull();
    $users->each(fn (User $user) => expect($user->notifications()->sole())
        ->type->toBe(InformationRequestResolved::class)
        ->data->message->toBe("An address for {$player->name} is now on Knuckleball."));

    // The same address can be asked for again later.
    informationRequests()->requestAddress($users->first(), $player);
    expect(InformationRequest::open()->count())->toBe(1);
});

test('rejected, expired and scheduled addresses leave the request open', function (Closure $state) {
    $player = Player::factory()->published()->create();
    informationRequests()->requestAddress(User::factory()->create(), $player);

    Address::factory()->create(['signer_id' => $player->signer->id, ...$state()]);

    expect(InformationRequest::sole()->isOpen())->toBeTrue();
})->with([
    'rejected' => fn () => ['published_at' => now()->subDay(), 'rejected' => true],
    'expired' => fn () => ['published_at' => now()->subWeek(), 'expires_at' => now()->subDay()],
    'scheduled' => fn () => ['published_at' => now()->addDay()],
]);

test('members can request and withdraw from the player page', function () {
    $user = User::factory()->create();
    $player = Player::factory()->published()->create();

    Livewire::actingAs($user)->test(ShowPlayer::class, ['player' => $player])
        ->assertSee('Request this address')
        ->call('toggleAddressRequest')
        ->assertSee('1 member wants this address')
        ->call('toggleAddressRequest')
        ->assertSee('Request this address');

    expect(InformationRequest::count())->toBe(0);
});

test('guests and unapproved members cannot request', function () {
    $player = Player::factory()->published()->create();

    Livewire::test(ShowPlayer::class, ['player' => $player])->call('toggleAddressRequest')->assertForbidden();
    Livewire::actingAs(User::factory()->create(['published_at' => null]))
        ->test(ShowPlayer::class, ['player' => $player])->call('toggleAddressRequest')->assertForbidden();
    $this->get(route('players.show', $player->slug))->assertSuccessful();
    auth()->logout();
    $this->get(route('requests.index'))->assertRedirect(route('login'));
});

test('members can request a missing player from the players page', function () {
    $category = Category::factory()->create();

    Livewire::actingAs(User::factory()->create())->test(ViewPlayers::class)
        ->callAction('requestPlayer', data: ['player_name' => 'Hersey Hawkins', 'category_id' => $category->id, 'note' => 'Hornets guard'])
        ->assertHasNoActionErrors();

    expect(InformationRequest::sole())
        ->player_name->toBe('Hersey Hawkins')
        ->supporters->first()->pivot->note->toBe('Hornets guard');
});

test('my requests shows only my requests and lets me withdraw', function () {
    $user = User::factory()->create();
    $mine = InformationRequest::factory()->missingPlayer('Hersey Hawkins')->create();
    $mine->supporters()->attach($user);
    $other = InformationRequest::factory()->missingPlayer('Lou Limmer')->create();
    $other->supporters()->attach(User::factory()->create());

    $this->actingAs($user)->get(route('requests.index'))->assertSuccessful()->assertSee('Hersey Hawkins')->assertDontSee('Lou Limmer');
    Livewire::actingAs($user)->test(MyRequests::class)->call('withdraw', $mine->id);

    expect($mine->fresh())->toBeNull()->and($other->fresh())->not->toBeNull();
});

test('editors see the most wanted first and can link an added player', function () {
    $member = User::factory()->create();
    $popular = InformationRequest::factory()->missingPlayer('Hersey Hawkins')->create();
    $popular->supporters()->attach([$member->id, User::factory()->create()->id]);
    $quiet = InformationRequest::factory()->create();
    $quiet->supporters()->attach($member);
    $player = Player::factory()->published()->create(['name' => 'Hersey Hawkins']);

    Livewire::actingAs(User::factory()->isSuperAdmin()->create())->test(ListInformationRequests::class)
        ->assertCanSeeTableRecords([$popular, $quiet], inOrder: true)
        ->callAction(TestAction::make('fulfill')->table($popular), data: ['player_id' => $player->id])
        ->assertHasNoActionErrors();

    expect($popular->fresh())->status->toBe(InformationRequestStatus::Fulfilled)->player_id->toBe($player->id)
        ->and($member->notifications()->sole()->data['path'])->toBe($player->path());
});

test('editors can decline with a reason', function () {
    $member = User::factory()->create();
    $request = InformationRequest::factory()->create();
    $request->supporters()->attach($member);

    Livewire::actingAs(User::factory()->isSuperAdmin()->create())->test(ListInformationRequests::class)
        ->callAction(TestAction::make('decline')->table($request), data: ['reason' => 'No longer signs by mail.']);

    expect($request->fresh()->status)->toBe(InformationRequestStatus::Declined)
        ->and($member->notifications()->sole()->data['message'])->toContain('No longer signs by mail.');
});

test('members cannot open the admin queue', function () {
    expect(User::factory()->create()->can('viewAny', InformationRequest::class))->toBeFalse();
});

test('merging players combines their address requests', function () {
    [$survivor, $duplicate] = Player::factory()->published()->count(2)->create()->all();
    $user = User::factory()->create();
    informationRequests()->requestAddress($user, $survivor);
    informationRequests()->requestAddress($user, $duplicate);
    informationRequests()->requestAddress(User::factory()->create(), $duplicate);

    app(PlayerMergeService::class)->merge($survivor, $duplicate);

    expect(InformationRequest::sole())->player_id->toBe($survivor->id)->supporters->toHaveCount(2);
});

test('merging moves a request the survivor does not have', function () {
    [$survivor, $duplicate] = Player::factory()->published()->count(2)->create()->all();
    informationRequests()->requestAddress(User::factory()->create(), $duplicate);

    app(PlayerMergeService::class)->merge($survivor, $duplicate);

    expect(informationRequests()->openAddressRequest($survivor))->not->toBeNull();
});

test('the app can request, list and withdraw', function () {
    $user = User::factory()->create();
    $player = Player::factory()->published()->create();
    $category = Category::factory()->create();
    Sanctum::actingAs($user);

    $requestId = $this->postJson(route('api.v1.players.address-request.store', $player))
        ->assertSuccessful()
        ->assertJsonPath('data.requested_by_me', true)
        ->assertJsonPath('data.supporters_count', 1)
        ->json('data.request_id');
    $this->postJson(route('api.v1.requests.players.store'), ['player_name' => 'Hersey Hawkins', 'category_id' => $category->id])->assertCreated();
    $this->getJson(route('api.v1.requests.index'))->assertSuccessful()->assertJsonCount(2, 'data')->assertJsonPath('meta.categories.0.id', $category->id);
    $this->deleteJson(route('api.v1.requests.destroy', $requestId))->assertNoContent();

    $this->getJson(route('api.v1.players.address-request.show', $player))->assertJsonPath('data.requested_by_me', false);
});

test('the app never exposes the address and rejects unapproved members and other members\' requests', function () {
    $player = Player::factory()->published()->create();
    Address::factory()->published()->create(['signer_id' => $player->signer->id, 'address_1' => '123 Secret Street']);
    $request = InformationRequest::factory()->create();
    $request->supporters()->attach(User::factory()->create());

    Sanctum::actingAs(User::factory()->create(['published_at' => null]));

    $this->getJson(route('api.v1.players.address-request.show', $player))
        ->assertJsonPath('data.has_address', true)->assertJsonPath('data.can_request', false)->assertDontSee('Secret');
    $this->postJson(route('api.v1.players.address-request.store', $player))->assertForbidden();
    $this->postJson(route('api.v1.requests.players.store'), ['player_name' => 'A', 'category_id' => 1])->assertForbidden();
    $this->deleteJson(route('api.v1.requests.destroy', $request->id))->assertNotFound();
});
