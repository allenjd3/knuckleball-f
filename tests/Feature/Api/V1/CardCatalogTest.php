<?php

use App\Models\CatalogCard;
use App\Models\Player;
use App\Models\User;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;
use Laravel\Sanctum\Sanctum;

beforeEach(function () {
    Storage::fake(config('knuckleball.card_images.disk'));
    config([
        'services.cardsight.key' => 'test-key',
        'services.ximilar.token' => null,
        'services.sportscardspro.token' => 'test-token',
        'knuckleball.card_intelligence.recognition_drivers' => ['cardsight'],
    ]);
    $this->user = User::factory()->create();
    Sanctum::actingAs($this->user);
});

function fakeProviders(array $card = []): void
{
    Http::fake([
        'api.cardsight.ai/*' => Http::response(['success' => true, 'detections' => [['confidence' => 'High', 'card' => [
            'id' => 'card-uuid', 'name' => 'Ken Griffey Jr.', 'year' => '1989', 'manufacturer' => 'Donruss', 'releaseId' => 'don-1989',
            'releaseName' => 'Baseball', 'setId' => 'base-set-uuid', 'setName' => 'Base Set', 'number' => '33', ...$card,
        ]]]]),
        'www.sportscardspro.com/*' => Http::response(['status' => 'success', 'id' => '123', 'loose-price' => 250, 'manual-only-price' => 8999, 'sales-volume' => '42']),
    ]);
}

function scanWithText(array $lines = [])
{
    return test()->postJson(route('api.v1.cards.scan'), [
        'image' => UploadedFile::fake()->image('card.jpg', 1024, 1400),
        'read_text' => $lines,
    ]);
}

function griffeyInCatalog(array $attributes = []): CatalogCard
{
    return CatalogCard::factory()->priced()->create([
        'lookup_key' => '1989|donruss|baseball|33|base|ken griffey jr',
        'player_name' => 'Ken Griffey Jr.', 'player_key' => 'ken griffey jr', 'year' => 1989, 'brand' => 'Donruss',
        'set_name' => 'Baseball', 'card_number' => '33', 'parallel' => 'Base', 'external_card_id' => 'card-uuid',
        ...$attributes,
    ]);
}

test('a provider scan is saved to the catalog with its price and photo', function () {
    fakeProviders();

    scanWithText()->assertCreated()->assertJsonPath('recognition.provider', 'cardsight');

    $catalogCard = CatalogCard::sole();
    expect($catalogCard->player_name)->toBe('Ken Griffey Jr.')
        ->and($catalogCard->card_number)->toBe('33')
        ->and($catalogCard->external_card_id)->toBe('card-uuid')
        ->and($catalogCard->scans_count)->toBe(1)
        ->and($catalogCard->catalog_hits_count)->toBe(0)
        ->and($catalogCard->image_path)->not->toBeNull()
        ->and($catalogCard->toPriceQuote()->estimatedRawValue)->toBe(2.5)
        ->and($catalogCard->priced_at)->not->toBeNull();
});

test('a card the phone can read is identified from the catalog without calling the providers', function () {
    $griffey = Player::factory()->published()->create(['name' => 'Ken Griffey Jr.']);
    $catalogCard = griffeyInCatalog();
    griffeyInCatalog(['lookup_key' => 'other', 'year' => 1990, 'card_number' => '365']);
    Http::fake();

    scanWithText(['33', 'KEN GRIFFEY JR.', 'OUTFIELD', 'DONRUSS', '© 1988 LEAF, INC.', 'HR 33 AVG .264'])
        ->assertCreated()
        ->assertJsonPath('recognition.provider', 'knuckleball')
        ->assertJsonPath('card.card_number', '33')
        ->assertJsonPath('card.player.id', $griffey->id)
        ->assertJsonPath('pricing.estimated_raw_value', 2.5);

    Http::assertNothingSent();
    expect($catalogCard->fresh())->scans_count->toBe(1)->catalog_hits_count->toBe(1)
        ->and($this->user->fresh()->userCards()->sole()->player_id)->toBe($griffey->id);
});

test('the catalog needs the card number plus the year or brand before it answers', function (array $lines) {
    griffeyInCatalog();
    fakeProviders();

    scanWithText($lines)->assertCreated()->assertJsonPath('recognition.provider', 'cardsight');

    Http::assertSent(fn ($request) => str_contains($request->url(), 'api.cardsight.ai'));
})->with([
    'name only' => [['KEN GRIFFEY JR.', 'MARINERS']],
    'name and brand, no number' => [['KEN GRIFFEY JR.', 'DONRUSS']],
    'name and number only' => [['KEN GRIFFEY JR.', '#33']],
    'another player' => [['BARRY BONDS', '33', 'DONRUSS']],
]);

test('parallels are only picked when the text names one', function () {
    griffeyInCatalog();
    $gold = griffeyInCatalog(['lookup_key' => 'gold', 'parallel' => 'Gold']);
    fakeProviders();

    scanWithText(['KEN GRIFFEY JR', '33', 'DONRUSS'])->assertJsonPath('recognition.provider', 'cardsight');

    Http::fake();
    scanWithText(['KEN GRIFFEY JR', '33', 'DONRUSS', 'GOLD'])->assertJsonPath('recognition.provider', 'knuckleball')->assertJsonPath('card.parallel', 'Gold');

    expect($gold->fresh()->catalog_hits_count)->toBe(1);
});

test('a fresh catalog price skips the pricing provider and a stale one is fetched again', function () {
    griffeyInCatalog(['price_quote' => ['estimatedRawValue' => 9.0, 'psa10Value' => null, 'bgs95Value' => null, 'annualSalesVolume' => null, 'productId' => null, 'provider' => 'sportscardspro']]);
    fakeProviders();

    scanWithText()->assertJsonPath('pricing.estimated_raw_value', 9);
    Http::assertNotSent(fn ($request) => str_contains($request->url(), 'sportscardspro'));

    CatalogCard::sole()->update(['priced_at' => now()->subDays(8)]);

    scanWithText()->assertJsonPath('pricing.estimated_raw_value', 2.5);
    expect(CatalogCard::sole()->priced_at->isToday())->toBeTrue();
});

test('reusing a catalog price does not make it look freshly priced', function () {
    $catalogCard = griffeyInCatalog();
    $pricedAt = $catalogCard->priced_at;
    Http::fake();

    scanWithText(['KEN GRIFFEY JR', '33', 'DONRUSS']);

    expect($catalogCard->fresh()->priced_at->timestamp)->toBe($pricedAt->timestamp);
});

test('catalog matching can be switched off', function () {
    config(['knuckleball.card_intelligence.catalog_matching' => false]);
    griffeyInCatalog();
    fakeProviders();

    scanWithText(['KEN GRIFFEY JR', '33', 'DONRUSS'])->assertJsonPath('recognition.provider', 'cardsight');
});
