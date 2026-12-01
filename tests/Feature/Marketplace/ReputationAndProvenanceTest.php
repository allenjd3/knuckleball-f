<?php

use App\Enums\OfferType;
use App\Exceptions\MarketplaceException;
use App\Livewire\ShowConversation;
use App\Livewire\ShowPlayer;
use App\Models\Player;
use App\Models\PostalMail;
use App\Models\User;
use App\Models\UserCard;
use App\Services\MarketplaceService;
use Illuminate\Support\Facades\Notification;
use Laravel\Sanctum\Sanctum;
use Livewire\Livewire;

beforeEach(fn () => Notification::fake());

function completedDeal(): array
{
    $seller = User::factory()->create(['pro_expires_at' => now()->addMonth()]);
    $buyer = User::factory()->create();
    $card = UserCard::factory()->for($seller)->forSale(20)->create();
    $service = app(MarketplaceService::class);
    $conversation = $service->conversationAbout($buyer, $card);
    $offer = $service->makeOffer($conversation, $buyer, OfferType::Cash, 20, null);
    $service->accept($offer, $seller);
    $service->complete($offer->fresh(), $seller);

    return [$seller, $buyer, $offer->fresh(), $conversation];
}

test('both members can review a completed deal once', function () {
    [$seller, $buyer, $offer] = completedDeal();
    $service = app(MarketplaceService::class);

    $service->review($offer, $buyer, 5, 'Fast shipper');
    $service->review($offer, $seller, 4, null);

    expect(fn () => $service->review($offer, $buyer, 3, null))->toThrow(MarketplaceException::class, 'already reviewed')
        ->and(fn () => $service->review($offer, User::factory()->create(), 5, null))->toThrow(MarketplaceException::class, 'Only the members')
        ->and($seller->marketplaceReputation()->toArray())->toMatchArray(['completed_deals' => 1, 'reviews_count' => 1, 'average_rating' => 5.0, 'label' => '1 deal · 5.0 rating'])
        ->and($buyer->marketplaceReputation()->averageRating)->toBe(4.0);
});

test('deals that are not completed cannot be reviewed', function () {
    $seller = User::factory()->create(['pro_expires_at' => now()->addMonth()]);
    $buyer = User::factory()->create();
    $card = UserCard::factory()->for($seller)->forSale()->create();
    $service = app(MarketplaceService::class);
    $offer = $service->makeOffer($service->conversationAbout($buyer, $card), $buyer, OfferType::Cash, 5, null);

    expect(fn () => $service->review($offer, $buyer, 5, null))->toThrow(MarketplaceException::class, 'already Pending')
        ->and(User::factory()->create()->marketplaceReputation()->label())->toBe('New trader');
});

test('members review a deal from the conversation page', function () {
    [$seller, $buyer, $offer, $conversation] = completedDeal();

    Livewire::actingAs($buyer)->test(ShowConversation::class, ['conversation' => $conversation])
        ->assertSee('How did it go with')
        ->call('review', $offer->id)
        ->assertHasErrors(["reviewRatings.{$offer->id}"])
        ->set("reviewRatings.{$offer->id}", 5)
        ->set("reviewComments.{$offer->id}", 'Great trade')
        ->call('review', $offer->id)
        ->assertSee('You rated this deal 5/5');

    Livewire::actingAs($seller)->test(ShowConversation::class, ['conversation' => $conversation])
        ->assertSee('rated you 5/5')
        ->assertSee('Great trade');
});

test('the review api works for deal members only', function () {
    [$seller, $buyer, $offer] = completedDeal();

    Sanctum::actingAs($buyer);
    $this->postJson(route('api.v1.offers.review', $offer), ['rating' => 6])->assertJsonValidationErrors(['rating']);
    $this->postJson(route('api.v1.offers.review', $offer), ['rating' => 4, 'comment' => 'Good'])->assertCreated();

    Sanctum::actingAs(User::factory()->create());
    $this->postJson(route('api.v1.offers.review', $offer), ['rating' => 1])->assertForbidden();
});

test('signed cards show their logged TTM return as provenance', function () {
    $seller = User::factory()->create(['pro_expires_at' => now()->addMonth()]);
    $player = Player::factory()->published()->create();
    $return = PostalMail::factory()->for($seller)->create([
        'signer_id' => $player->signer->id, 'date_sent' => now()->subDays(40), 'returned_date' => now()->subDays(20),
    ]);
    PostalMail::factory()->for($seller)->failed()->create(['signer_id' => $player->signer->id]);
    PostalMail::factory()->create(['signer_id' => $player->signer->id, 'returned_date' => now()]);

    $signed = UserCard::factory()->for($seller)->signed()->forSale(30)->create(['player_id' => $player->id]);
    $unsigned = UserCard::factory()->for($seller)->unsigned()->create(['player_id' => $player->id]);

    expect($signed->provenanceReturn()?->id)->toBe($return->id)
        ->and($unsigned->provenanceReturn())->toBeNull();

    Livewire::actingAs(User::factory()->create())->test(ShowPlayer::class, ['player' => $player])
        ->assertSee('TTM return logged ' . $return->returned_date->format('M j, Y'))
        ->assertSee('New trader');
});

test('signed cards without a logged return have no provenance', function () {
    $card = UserCard::factory()->signed()->create();

    expect($card->provenanceReturn())->toBeNull();
});
