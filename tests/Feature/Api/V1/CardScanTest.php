<?php

use App\Enums\TtmStatus;
use App\Models\CardSet;
use App\Models\Category;
use App\Models\Player;
use App\Models\SetChecklistItem;
use App\Models\Team;
use App\Models\User;
use App\Models\UserCard;
use App\Models\UserTrackedSet;
use App\Services\CardIntelligence\CardRecognitionService;
use App\Services\CardIntelligence\Data\RecognizedCard;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;
use Laravel\Sanctum\Sanctum;

beforeEach(function () {
    Storage::fake(config('knuckleball.card_images.disk'));
    config([
        'services.cardsight.key' => 'test-key',
        'services.ximilar.token' => 'test-token',
        'services.sportscardspro.token' => 'test-token',
    ]);
});

function fakeCardSight(array $card): void
{
    Http::fake([
        'api.cardsight.ai/*' => Http::response([
            'success' => true,
            'detections' => [['confidence' => 'High', 'zIndex' => 0, 'card' => $card]],
            'detectedCount' => 1,
            'identifiedCount' => 1,
        ]),
        'www.sportscardspro.com/*' => Http::response([
            'status' => 'success',
            'id' => '123',
            'loose-price' => 250,
            'manual-only-price' => 8999,
            'box-only-price' => 4500,
            'sales-volume' => '42',
        ]),
    ]);
}

/**
 * A detection card in CardSight's documented response shape.
 */
function griffeyCard(array $overrides = []): array
{
    return [
        'id' => 'card-uuid',
        'name' => 'Ken Griffey Jr.',
        'year' => '1989',
        'manufacturer' => 'Donruss',
        'releaseId' => 'don-1989',
        'releaseName' => 'Baseball',
        'setId' => 'base-set-uuid',
        'setName' => 'Base Set',
        'number' => '33',
        ...$overrides,
    ];
}

test('scanning a card adds it to my collection and lights up the matching set slot', function () {
    $user = User::factory()->create();
    $griffey = Player::factory()->published()->create(['name' => 'Ken Griffey Jr.']);
    $set = CardSet::factory()->create([
        'external_set_id' => 'cardsight:don-1989', 'name' => 'Baseball', 'year' => 1989, 'manufacturer' => 'Donruss', 'total_card_count' => 660,
    ]);
    SetChecklistItem::factory()->for($set, 'cardSet')->create(['card_number' => '33', 'player_id' => $griffey->id]);
    fakeCardSight(griffeyCard());

    Sanctum::actingAs($user);

    $response = $this->postJson(route('api.v1.cards.scan'), [
        'image' => UploadedFile::fake()->image('card.jpg', 1024, 1400),
        'storage_location' => 'Box 2, Row 1',
    ]);

    $response->assertCreated()
        ->assertJsonPath('card.player.id', $griffey->id)
        ->assertJsonPath('card.card_set.id', $set->id)
        ->assertJsonPath('card.card_number', '33')
        ->assertJsonPath('card.storage_location', 'Box 2, Row 1')
        ->assertJsonPath('card.ttm_status', 'unsigned')
        ->assertJsonPath('card.estimated_raw_value', 2.5)
        ->assertJsonPath('card.last_sold_graded_value', 89.99)
        ->assertJsonPath('pricing.annual_sales_volume', 42)
        ->assertJsonPath('set_progress.total', 660)
        ->assertJsonPath('set_progress.owned', 1)
        ->assertJsonPath('ttm_confidence.player_id', $griffey->id)
        ->assertJsonPath('remaining_free_scans', 49);

    $card = UserCard::sole();
    expect($card->front_image_path)->not->toBeNull()
        ->and(SetChecklistItem::count())->toBe(1)
        ->and(UserTrackedSet::where('user_id', $user->id)->where('card_set_id', $set->id)->exists())->toBeTrue();
    Storage::disk(config('knuckleball.card_images.disk'))->assertExists($card->front_image_path);
});

test('scanning a card from an unknown set creates a catalog set and checklist slot', function () {
    $user = User::factory()->create();
    fakeCardSight(griffeyCard([
        'year' => '2023',
        'releaseId' => null,
        'releaseName' => 'Update',
        'number' => 'US100',
        'numberedTo' => 2023,
        'parallelSuggestions' => [['id' => 'p1', 'name' => 'Gold', 'numberedTo' => 2023, 'confidence' => 'High']],
    ]));

    Sanctum::actingAs($user);

    $this->postJson(route('api.v1.cards.scan'), ['image' => UploadedFile::fake()->image('card.jpg')])
        ->assertCreated()
        ->assertJsonPath('card.parallel', 'Gold')
        ->assertJsonPath('card.rarity_label', '/2023')
        ->assertJsonPath('card.player', null)
        ->assertJsonPath('card.player_name', 'Ken Griffey Jr.');

    $set = CardSet::sole();
    expect($set->external_set_id)->toBe('kb:2023-donruss-update')
        ->and($set->checklistItems()->sole()->only(['card_number', 'parallel']))->toBe(['card_number' => 'US100', 'parallel' => 'Gold']);

    // Scanning the same card again reuses the set instead of duplicating it.
    $this->postJson(route('api.v1.cards.scan'), ['image' => UploadedFile::fake()->image('card.jpg')])->assertCreated();
    expect(CardSet::count())->toBe(1)->and(UserCard::count())->toBe(2);
});

test('auto add to set can be turned off', function () {
    $user = User::factory()->create();
    fakeCardSight(griffeyCard());

    Sanctum::actingAs($user);

    $this->postJson(route('api.v1.cards.scan'), ['image' => UploadedFile::fake()->image('card.jpg'), 'auto_add_to_set' => false])
        ->assertCreated();

    expect(SetChecklistItem::count())->toBe(0)->and(UserTrackedSet::count())->toBe(0);
});

test('recognition falls back to Ximilar when CardSight fails', function () {
    config(['knuckleball.card_intelligence.recognition_drivers' => ['cardsight', 'ximilar']]);
    $user = User::factory()->create();
    Http::fake([
        'api.cardsight.ai/*' => Http::response('Server error', 500),
        'api.ximilar.com/*' => Http::response(['records' => [['_objects' => [[
            'prob' => 0.9,
            'name' => 'Card',
            '_identification' => ['best_match' => ['name' => 'Mike Trout', 'year' => '2011', 'company' => 'Topps', 'set_name' => 'Update', 'card_number' => '#US175', 'card_type' => 'Rookie Card']],
        ]]]]]),
        'www.sportscardspro.com/*' => Http::response(['status' => 'error']),
    ]);

    Sanctum::actingAs($user);

    $this->postJson(route('api.v1.cards.scan'), ['image' => UploadedFile::fake()->image('card.jpg')])
        ->assertCreated()
        ->assertJsonPath('recognition.provider', 'ximilar')
        ->assertJsonPath('card.card_number', 'US175')
        ->assertJsonPath('card.rarity_label', 'Rookie Card')
        ->assertJsonPath('card.estimated_raw_value', null);
});

test('an unrecognized card is rejected and does not use a free scan', function () {
    $user = User::factory()->create();
    Http::fake(['*' => Http::response([], 200)]);

    Sanctum::actingAs($user);

    $this->postJson(route('api.v1.cards.scan'), ['image' => UploadedFile::fake()->image('card.jpg')])
        ->assertUnprocessable();

    expect($user->fresh()->monthly_scan_count)->toBe(0);
});

test('free members are capped at 50 scans per month', function () {
    $user = User::factory()->create(['monthly_scan_count' => 50, 'scan_count_reset_at' => now()->addDays(10)]);
    fakeCardSight(griffeyCard());

    Sanctum::actingAs($user);

    $this->postJson(route('api.v1.cards.scan'), ['image' => UploadedFile::fake()->image('card.jpg')])
        ->assertStatus(402)
        ->assertJsonPath('upgrade_required', true)
        ->assertJsonPath('free_scan_limit', 50);

    expect(UserCard::count())->toBe(0);
    Http::assertNothingSent();
});

test('the 50th free scan is allowed and the 51st is blocked', function () {
    $user = User::factory()->create(['monthly_scan_count' => 49, 'scan_count_reset_at' => now()->addDays(10)]);
    fakeCardSight(griffeyCard());

    Sanctum::actingAs($user);

    $this->postJson(route('api.v1.cards.scan'), ['image' => UploadedFile::fake()->image('card.jpg')])
        ->assertCreated()
        ->assertJsonPath('remaining_free_scans', 0);

    $this->postJson(route('api.v1.cards.scan'), ['image' => UploadedFile::fake()->image('card.jpg')])
        ->assertStatus(402);
});

test('the free scan allowance resets once the monthly window passes', function () {
    $user = User::factory()->create(['monthly_scan_count' => 50, 'scan_count_reset_at' => now()->subDay()]);
    fakeCardSight(griffeyCard());

    Sanctum::actingAs($user);

    $this->postJson(route('api.v1.cards.scan'), ['image' => UploadedFile::fake()->image('card.jpg')])
        ->assertCreated()
        ->assertJsonPath('remaining_free_scans', 49);
});

test('pro members scan without a cap', function () {
    $user = User::factory()->create(['monthly_scan_count' => 500, 'pro_expires_at' => now()->addMonth()]);
    fakeCardSight(griffeyCard());

    Sanctum::actingAs($user);

    $this->postJson(route('api.v1.cards.scan'), ['image' => UploadedFile::fake()->image('card.jpg')])
        ->assertCreated()
        ->assertJsonPath('remaining_free_scans', null);

    expect(UserCard::where('ttm_status', TtmStatus::Unsigned)->count())->toBe(1);
});

test('scanning requires authentication and an image', function () {
    $this->postJson(route('api.v1.cards.scan'))->assertUnauthorized();

    Sanctum::actingAs(User::factory()->create());
    $this->postJson(route('api.v1.cards.scan'))->assertJsonValidationErrors(['image']);
});

test('cardsight subsets, attributes and confidence tiers are mapped', function () {
    $user = User::factory()->create();
    fakeCardSight(griffeyCard([
        'releaseName' => 'Donruss Baseball',
        'setName' => 'Rated Rookies',
        'attributes' => ['Rookie'],
        'numberedTo' => 99,
    ]));

    Sanctum::actingAs($user);

    $this->postJson(route('api.v1.cards.scan'), ['image' => UploadedFile::fake()->image('card.jpg')])
        ->assertCreated()
        ->assertJsonPath('card.parallel', 'Rated Rookies')
        ->assertJsonPath('card.rarity_label', 'Rookie · /99')
        ->assertJsonPath('card.set_label', '1989 Donruss Baseball')
        ->assertJsonPath('recognition.confidence', 0.95);
});

test('set-level cardsight matches without a player fall back to ximilar', function () {
    config(['knuckleball.card_intelligence.recognition_drivers' => ['cardsight', 'ximilar']]);
    $user = User::factory()->create();
    Http::fake([
        'api.cardsight.ai/*' => Http::response(['success' => true, 'detections' => [['confidence' => 'Low', 'card' => ['releaseName' => 'Baseball', 'year' => '1989']]]]),
        'api.ximilar.com/*' => Http::response(['records' => [['_objects' => [[
            '_identification' => ['best_match' => ['name' => 'Ken Griffey Jr.', 'year' => 1989, 'company' => 'Upper Deck', 'set_name' => 'Baseball', 'card_number' => '1']],
        ]]]]]),
        'www.sportscardspro.com/*' => Http::response(['status' => 'error']),
    ]);

    Sanctum::actingAs($user);

    $this->postJson(route('api.v1.cards.scan'), ['image' => UploadedFile::fake()->image('card.jpg')])
        ->assertCreated()
        ->assertJsonPath('recognition.provider', 'ximilar');
});

test('scanning works on cardsight alone with ximilar switched off', function () {
    config(['knuckleball.card_intelligence.recognition_drivers' => ['cardsight'], 'services.ximilar.token' => null]);
    $this->app->forgetInstance(CardRecognitionService::class);
    $user = User::factory()->create();
    fakeCardSight(griffeyCard());

    expect(collect(app(CardRecognitionService::class)->drivers())->map->name()->all())->toBe(['cardsight']);

    Sanctum::actingAs($user);
    $this->postJson(route('api.v1.cards.scan'), ['image' => UploadedFile::fake()->image('card.jpg')])
        ->assertCreated()
        ->assertJsonPath('recognition.provider', 'cardsight');

    Http::assertNotSent(fn ($request) => str_contains($request->url(), 'ximilar'));
});

test('an unrecognized card without a fallback asks for a manual add', function () {
    config(['knuckleball.card_intelligence.recognition_drivers' => ['cardsight']]);
    $this->app->forgetInstance(CardRecognitionService::class);
    Http::fake(['api.cardsight.ai/*' => Http::response(['success' => false, 'detections' => [], 'detectedCount' => 0, 'identifiedCount' => 0])]);

    Sanctum::actingAs(User::factory()->create());
    $this->postJson(route('api.v1.cards.scan'), ['image' => UploadedFile::fake()->image('card.jpg')])
        ->assertUnprocessable()
        ->assertJsonPath('message', "We couldn't identify that card. Try a sharper photo or add it manually.");
});

/**
 * @param  array<int, array<string, mixed>>  $raw
 * @param  array<int, array<string, mixed>>  $graded
 */
function fakeCardSightPricing(array $raw, array $graded = [], array $card = []): void
{
    config(['knuckleball.card_intelligence.pricing_driver' => 'cardsight']);
    Http::fake([
        'api.cardsight.ai/v1/pricing/*' => Http::response(['raw' => ['count' => count($raw), 'records' => $raw], 'graded' => $graded]),
        'api.cardsight.ai/*' => Http::response(['success' => true, 'detections' => [['confidence' => 'High', 'card' => griffeyCard($card)]]]),
    ]);
}

test('cardsight pricing uses the median completed sale and the psa 10 comp', function () {
    fakeCardSightPricing(
        [
            ['price' => 2, 'listing_type' => 'auction'],
            ['price' => 4, 'listing_type' => 'auction'],
            ['price' => 500, 'listing_type' => 'fixed'],
        ],
        [['company_name' => 'PSA', 'grades' => [
            ['grade_value' => '9', 'records' => [['price' => 20, 'listing_type' => 'auction']]],
            ['grade_value' => '10', 'records' => [['price' => 75.5, 'listing_type' => 'auction']]],
        ]]],
    );
    Sanctum::actingAs(User::factory()->create());

    $this->postJson(route('api.v1.cards.scan'), ['image' => UploadedFile::fake()->image('card.jpg')])
        ->assertCreated()
        ->assertJsonPath('pricing.provider', 'cardsight')
        ->assertJsonPath('card.estimated_raw_value', 3)
        ->assertJsonPath('card.last_sold_graded_value', 75.5);

    Http::assertSent(fn ($request) => str_contains($request->url(), '/pricing/card-uuid') && $request['parallel_id'] === 'null');
    Http::assertNotSent(fn ($request) => str_contains($request->url(), 'sportscardspro'));
});

test('cardsight pricing falls back to asking prices and prices the matched parallel', function () {
    fakeCardSightPricing(
        [['price' => 1, 'listing_type' => 'fixed'], ['price' => 2, 'listing_type' => 'fixed'], ['price' => 9, 'listing_type' => 'fixed']],
        [],
        ['parallelSuggestions' => [['id' => 'gold-uuid', 'name' => 'Gold']]],
    );
    Sanctum::actingAs(User::factory()->create());

    $this->postJson(route('api.v1.cards.scan'), ['image' => UploadedFile::fake()->image('card.jpg')])
        ->assertCreated()
        ->assertJsonPath('card.estimated_raw_value', 2)
        ->assertJsonPath('card.last_sold_graded_value', null);

    Http::assertSent(fn ($request) => str_contains($request->url(), '/pricing/') && $request['parallel_id'] === 'gold-uuid');
});

test('a cardsight pricing outage still adds the card', function () {
    config(['knuckleball.card_intelligence.pricing_driver' => 'cardsight']);
    Http::fake([
        'api.cardsight.ai/v1/pricing/*' => Http::response('down', 500),
        'api.cardsight.ai/*' => Http::response(['success' => true, 'detections' => [['confidence' => 'High', 'card' => griffeyCard()]]]),
    ]);
    Sanctum::actingAs(User::factory()->create());

    $this->postJson(route('api.v1.cards.scan'), ['image' => UploadedFile::fake()->image('card.jpg')])
        ->assertCreated()
        ->assertJsonPath('pricing', null)
        ->assertJsonPath('card.estimated_raw_value', null);
});

test('repeat scans keep their price when the cache blocks objects', function () {
    config(['cache.default' => 'database', 'cache.serializable_classes' => false]);
    fakeCardSightPricing([['price' => 3, 'listing_type' => 'auction']]);
    Sanctum::actingAs(User::factory()->create());

    foreach (range(1, 2) as $scan) {
        $this->postJson(route('api.v1.cards.scan'), ['image' => UploadedFile::fake()->image('card.jpg')])
            ->assertCreated()
            ->assertJsonPath('card.estimated_raw_value', 3);
    }
});

test('season years are filed under the year they started', function (mixed $year, ?int $expected) {
    expect(RecognizedCard::parseYear($year))->toBe($expected);
})->with([
    ['1989', 1989],
    [1989, 1989],
    ['1995-96', 1995],
    ['1999-00', 1999],
    ['2023/24', 2023],
    ['2023-2024', 2023],
    ['', null],
    [null, null],
    ['unknown', null],
    ['19955', null],
]);

test('scanning a season card labels its set and fills in a missing set year', function () {
    $set = CardSet::factory()->create([
        'external_set_id' => 'cardsight:fleer-1995', 'name' => 'Fleer', 'year' => null, 'manufacturer' => 'Fleer',
    ]);
    fakeCardSight(griffeyCard(['year' => '1995-96', 'manufacturer' => 'Fleer', 'releaseId' => 'fleer-1995', 'releaseName' => 'Fleer']));
    Sanctum::actingAs(User::factory()->create());

    $this->postJson(route('api.v1.cards.scan'), ['image' => UploadedFile::fake()->image('card.jpg')])
        ->assertCreated()
        ->assertJsonPath('recognition.year', 1995)
        ->assertJsonPath('card.set_label', '1995 Fleer Baseball');

    expect(CardSet::sole()->is($set))->toBeTrue()
        ->and($set->fresh()->year)->toBe(1995);
});

test('scanning never overwrites a set year that is already filled in', function () {
    $set = CardSet::factory()->create(['external_set_id' => 'cardsight:don-1989', 'year' => 1990]);
    fakeCardSight(griffeyCard());
    Sanctum::actingAs(User::factory()->create());

    $this->postJson(route('api.v1.cards.scan'), ['image' => UploadedFile::fake()->image('card.jpg')])->assertCreated();

    expect($set->fresh()->year)->toBe(1990);
});

test('a card can be scanned in as already signed', function () {
    $user = User::factory()->create();
    fakeCardSight(griffeyCard());
    Sanctum::actingAs($user);

    $this->postJson(route('api.v1.cards.scan'), ['image' => UploadedFile::fake()->image('card.jpg'), 'is_signed' => '1'])
        ->assertCreated()
        ->assertJsonPath('card.ttm_status', 'signed')
        ->assertJsonPath('card.returned_at', null)
        ->assertJsonPath('set_progress.signed', 1);
});

/**
 * @param  array<string, mixed>  $card
 */
function fakeCardSightWithSegments(array $card): void
{
    Http::fake([
        'api.cardsight.ai/v1/catalog/segments*' => Http::response(['segments' => [
            ['id' => 'seg-basketball', 'name' => 'Basketball'],
            ['id' => 'seg-baseball', 'name' => 'Baseball'],
        ]]),
        'api.cardsight.ai/*' => Http::response(['success' => true, 'detections' => [['confidence' => 'High', 'card' => griffeyCard($card)]]]),
        'www.sportscardspro.com/*' => Http::response(['status' => 'error']),
    ]);
}

test('scanned sets carry the sport cardsight identified', function () {
    fakeCardSightWithSegments(['segmentId' => 'seg-basketball', 'name' => 'Hersey Hawkins', 'year' => '1995-96', 'manufacturer' => 'Fleer', 'releaseId' => 'fleer', 'releaseName' => 'Fleer']);
    Sanctum::actingAs(User::factory()->create());

    $this->postJson(route('api.v1.cards.scan'), ['image' => UploadedFile::fake()->image('card.jpg')])
        ->assertCreated()
        ->assertJsonPath('recognition.sport', 'basketball')
        ->assertJsonPath('card.card_set.sport', 'basketball')
        ->assertJsonPath('card.set_label', '1995 Fleer Basketball');
});

test('sets with the same name in different sports stay separate', function () {
    CardSet::factory()->create(['external_set_id' => 'cardsight:other', 'name' => 'Fleer', 'manufacturer' => 'Fleer', 'year' => 1995, 'sport' => 'baseball']);
    fakeCardSightWithSegments(['segmentId' => 'seg-basketball', 'year' => '1995-96', 'manufacturer' => 'Fleer', 'releaseId' => null, 'releaseName' => 'Fleer']);
    Sanctum::actingAs(User::factory()->create());

    $this->postJson(route('api.v1.cards.scan'), ['image' => UploadedFile::fake()->image('card.jpg')])
        ->assertCreated()
        ->assertJsonPath('card.set_label', '1995 Fleer Basketball');

    expect(CardSet::pluck('sport')->sort()->values()->all())->toBe(['baseball', 'basketball']);
});

test('the sport falls back to the player category when the provider has none', function () {
    $category = Category::factory()->create(['name' => 'Basketball']);
    Player::factory()->for(Team::factory()->create(['category_id' => $category->id]))->create(['name' => 'Ken Griffey Jr.']);
    fakeCardSight(griffeyCard(['releaseName' => 'Hoops']));
    Sanctum::actingAs(User::factory()->create());

    $this->postJson(route('api.v1.cards.scan'), ['image' => UploadedFile::fake()->image('card.jpg')])
        ->assertCreated()
        ->assertJsonPath('card.card_set.sport', 'basketball');
});

test('a failed sport lookup still adds the card', function () {
    Http::fake([
        'api.cardsight.ai/v1/catalog/segments*' => Http::response('down', 500),
        'api.cardsight.ai/*' => Http::response(['success' => true, 'detections' => [['confidence' => 'High', 'card' => griffeyCard(['segmentId' => 'seg-x'])]]]),
        'www.sportscardspro.com/*' => Http::response(['status' => 'error']),
    ]);
    Sanctum::actingAs(User::factory()->create());

    $this->postJson(route('api.v1.cards.scan'), ['image' => UploadedFile::fake()->image('card.jpg')])
        ->assertCreated()
        ->assertJsonPath('card.card_set.sport', null);
});
