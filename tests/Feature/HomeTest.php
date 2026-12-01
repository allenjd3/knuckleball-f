<?php

use App\Actions\CreateFeedItem;
use App\Models\Card;
use App\Models\CardSet;
use App\Models\Player;
use App\Models\PostalMail;
use App\Models\User;
use Illuminate\Support\Facades\DB;

it('shows guest calls to action and the primary navigation', function () {
    $this->get(route('home'))
        ->assertSuccessful()
        ->assertSee('Legends on cardboard.')
        ->assertSee('Log In')
        ->assertSee('Start Collecting Free')
        ->assertSee('Create Free Account')
        ->assertSeeInOrder(['Feed', 'TTM Database', 'My Collection', 'My Sets', 'My Packs'])
        ->assertDontSee('Add Item');
});

it('shows member actions instead of sign up links when authenticated', function () {
    $this->actingAs(User::factory()->create())
        ->get(route('home'))
        ->assertSuccessful()
        ->assertSee('TTM Database')
        ->assertSee('Add Item')
        ->assertSee('Search the TTM Database')
        ->assertDontSee('Start Collecting Free')
        ->assertDontSee('Create Free Account')
        ->assertDontSee('Log In');
});

it('keeps admin panel access in the account menu for editors and admins only', function () {
    $this->actingAs(User::factory()->isSuperAdmin()->create())->get(route('home'))->assertSee('Admin Panel');
    $this->actingAs(User::factory()->create())->get(route('home'))->assertDontSee('Admin Panel');
});

it('contains no em dashes for guests or members', function () {
    $this->get(route('home'))->assertDontSee('—');
    $this->actingAs(User::factory()->create())->get(route('home'))->assertDontSee('—');
});

it('searches the ttm database from the hero form', function () {
    $this->get(route('home'))->assertSee('action="' . route('players.index') . '"', false)->assertSee('name="search"', false);

    Player::factory()->published()->create(['name' => 'Mark Grace']);
    CardSet::create(['user_id' => User::factory()->create()->id, 'name' => 'Base Set', 'year' => 1989, 'manufacturer' => 'Donruss', 'is_public' => true]);

    $this->get(route('players.index', ['search' => 'Mark Grace']))->assertSee('Mark Grace');
    $this->get(route('players.index', ['search' => '1989 Donruss']))->assertSee('Matching sets')->assertSee('Base Set');
});

it('leaves failed returns out of the ticker', function () {
    $failed = PostalMail::factory()->failed()->create(['returned_date' => now()->subDay()]);
    $sent = PostalMail::factory()->unReturned()->create();
    CreateFeedItem::execute($failed, $failed->comment);
    CreateFeedItem::execute($sent, $sent->comment);

    $this->get(route('home'))
        ->assertSuccessful()
        ->assertDontSee('@' . basename($failed->user->path()))
        ->assertSee('@' . basename($sent->user->path()) . ' sent:');
});

it('does not add queries as homepage returns grow', function () {
    $seed = function (int $count): void {
        foreach (range(1, $count) as $i) {
            $player = Player::factory()->published()->create();
            $mail = PostalMail::factory()->returned()->create(['signer_id' => $player->signer->id]);
            Card::factory()->for($mail)->for(User::factory())->create()->media()->create(['url' => "cards/{$i}.jpg"]);
        }
    };
    $countQueries = function (): int {
        cache()->flush();
        DB::flushQueryLog();
        DB::enableQueryLog();
        $this->get(route('home'))->assertSuccessful();

        return count(DB::getQueryLog());
    };

    $seed(1);
    $one = $countQueries();
    $seed(4);

    expect($countQueries())->toBe($one);
});

it('does not reveal how many users there are', function () {
    User::factory()->count(3)->create();

    $this->get(route('home'))->assertSuccessful()->assertDontSee('COLLECTORS');
});

it('ties the free promise to the ttm database', function () {
    $this->get(route('home'))->assertSeeInOrder(['The TTM Database', 'No Paywalls for Outdated Data.', 'Search the TTM Database']);
});

it('shows coming soon until the app store link is set', function () {
    config(['knuckleball.app_store_url' => null]);
    $this->get(route('home'))->assertSee('Coming soon to the App Store')->assertDontSee('Get it on the App Store');

    config(['knuckleball.app_store_url' => 'https://apps.apple.com/app/knuckleball']);
    $this->get(route('home'))->assertSee('href="https://apps.apple.com/app/knuckleball"', false)->assertDontSee('Coming soon to the App Store');
});
