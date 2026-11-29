<?php

use App\Enums\TtmStatus;
use App\Models\CardSet;
use App\Models\Player;
use App\Models\SetChecklistItem;
use App\Models\User;
use App\Models\UserCard;
use App\Models\UserTrackedSet;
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
        'api.cardsight.ai/*' => Http::response(['detections' => [['confidence' => 0.97, 'card' => $card]]]),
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

function griffeyCard(array $overrides = []): array
{
    return [
        'name' => 'Ken Griffey Jr.',
        'year' => 1989,
        'manufacturer' => 'Donruss',
        'number' => '33',
        'set' => ['id' => 'don-1989', 'name' => 'Baseball', 'year' => 1989],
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
    fakeCardSight(griffeyCard(['year' => 2023, 'set' => ['name' => 'Update', 'year' => 2023], 'number' => 'US100', 'parallel' => ['name' => 'Gold', 'numberedTo' => 2023]]));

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
    $user = User::factory()->create();
    Http::fake([
        'api.cardsight.ai/*' => Http::response('Server error', 500),
        'api.ximilar.com/*' => Http::response(['records' => [['_objects' => [[
            'prob' => 0.9,
            '_identification' => ['best_match' => ['name' => 'Mike Trout', 'year' => 2011, 'company' => 'Topps', 'set_name' => 'Update', 'card_number' => '#US175']],
        ]]]]]),
        'www.sportscardspro.com/*' => Http::response(['status' => 'error']),
    ]);

    Sanctum::actingAs($user);

    $this->postJson(route('api.v1.cards.scan'), ['image' => UploadedFile::fake()->image('card.jpg')])
        ->assertCreated()
        ->assertJsonPath('recognition.provider', 'ximilar')
        ->assertJsonPath('card.card_number', 'US175')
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
