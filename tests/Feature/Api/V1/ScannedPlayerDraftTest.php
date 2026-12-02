<?php

use App\Livewire\ViewPlayers;
use App\Models\Category;
use App\Models\Player;
use App\Models\PostalMail;
use App\Models\User;
use App\Models\UserCard;
use App\Services\CardIntelligence\TtmMomentumService;
use Illuminate\Http\Client\Factory;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;
use Laravel\Sanctum\Sanctum;
use Livewire\Livewire;

beforeEach(function () {
    Storage::fake(config('knuckleball.card_images.disk'));
    config(['services.cardsight.key' => 'test-key', 'services.sportscardspro.token' => 'test-token', 'knuckleball.card_intelligence.recognition_drivers' => ['cardsight']]);
    $this->user = User::factory()->create();
    Category::factory()->create(['name' => 'Baseball']);
    Category::factory()->create(['name' => 'Boxing / MMA']);
    Sanctum::actingAs($this->user);
});

function scanCard(array $card, string $confidence = 'High')
{
    Http::swap(new Factory);
    Http::fake([
        'api.cardsight.ai/v1/catalog/segments*' => Http::response(['segments' => [['id' => 'seg-baseball', 'name' => 'Baseball'], ['id' => 'seg-tcg', 'name' => 'Pokemon']]]),
        'api.cardsight.ai/*' => Http::response(['success' => true, 'detections' => [['confidence' => $confidence, 'card' => [
            'id' => 'c', 'name' => 'Rollie Fingers', 'year' => '1985', 'manufacturer' => 'Topps', 'releaseId' => 'r', 'releaseName' => 'Topps',
            'setName' => 'Base Set', 'number' => '750', 'segmentId' => 'seg-baseball', ...$card,
        ]]]]),
        'www.sportscardspro.com/*' => Http::response(['status' => 'error']),
    ]);

    return test()->postJson(route('api.v1.cards.scan'), ['image' => UploadedFile::fake()->image('card.jpg')]);
}

test('a scanned player who is not listed is added as a draft for review', function () {
    scanCard([])->assertCreated()->assertJsonPath('card.player.name', 'Rollie Fingers')->assertJsonPath('card.player.pending_review', true);

    $player = Player::sole();
    expect($player->published_at)->toBeNull()
        ->and($player->category->name)->toBe('Baseball')
        ->and($player->team_id)->toBeNull()
        ->and($player->scanned_at)->not->toBeNull()
        ->and($player->user_id)->toBe($this->user->id)
        ->and($player->note)->toContain('1985 Topps #750 (Baseball)')
        ->and($player->signer)->not->toBeNull()
        ->and(UserCard::sole()->player_id)->toBe($player->id);

    Livewire::test(ViewPlayers::class)->assertDontSee('Rollie Fingers');
});

test('scanning the same player again reuses the draft or the listed player', function () {
    scanCard([]);
    scanCard(['name' => 'rollie  fingers']);
    expect(Player::count())->toBe(1);

    $listed = Player::factory()->published()->create(['name' => 'Ken Griffey Jr.']);
    scanCard(['name' => 'Ken Griffey Jr'])->assertJsonPath('card.player.id', $listed->id)->assertJsonPath('card.player.pending_review', false);
    expect(Player::count())->toBe(2);
});

test('only confident scans of real people in a sport become drafts', function (array $card, string $confidence) {
    scanCard($card, $confidence)->assertCreated();

    expect(Player::count())->toBe(0)->and(UserCard::sole()->player_id)->toBeNull();
})->with([
    'low confidence' => [[], 'Low'],
    'not a sport' => [['segmentId' => 'seg-tcg', 'name' => 'Pikachu Holo'], 'High'],
    'unknown sport' => [['segmentId' => null], 'High'],
    'team card' => [['name' => 'Milwaukee Brewers Team'], 'High'],
    'checklist' => [['name' => 'Checklist 661-792'], 'High'],
    'two players' => [['name' => 'Fingers and Gossage'], 'High'],
    'one word' => [['name' => 'Fingers'], 'High'],
    'offensive' => [['name' => 'Shit Head'], 'High'],
]);

test('the site ttm rate comes back for listed players', function () {
    $player = Player::factory()->published()->create(['name' => 'Rollie Fingers']);
    PostalMail::factory()->count(3)->returned()->create(['signer_id' => $player->signer->id]);

    scanCard([])->assertJsonPath('ttm_confidence.player_id', $player->id)->assertJsonPath('ttm_confidence.all_time_returns', 3);
    expect(app(TtmMomentumService::class)->scoreForPlayer($player)->score)->toBeGreaterThan(0);
});

test('a published player without a team shows under their category', function () {
    $category = Category::firstWhere('name', 'Baseball');
    Player::factory()->published()->create(['name' => 'No Team Ned', 'team_id' => null, 'category_id' => $category->id]);

    Livewire::test(ViewPlayers::class)->call('setCategoryTab', $category->id)->assertSee('No Team Ned');
    Livewire::test(ViewPlayers::class)->call('setCategoryTab', Category::firstWhere('name', 'Boxing / MMA')->id)->assertDontSee('No Team Ned');
});
