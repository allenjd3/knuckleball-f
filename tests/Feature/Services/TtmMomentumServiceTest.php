<?php

use App\Models\Player;
use App\Models\PostalMail;
use App\Models\User;
use App\Models\UserCard;
use App\Services\CardIntelligence\Data\TtmConfidence;
use App\Services\CardIntelligence\TtmMomentumService;

function logMail(Player $player, array $attributes): PostalMail
{
    return PostalMail::factory()->create([
        'signer_id' => $player->signer->id,
        'is_failed' => false,
        ...$attributes,
    ]);
}

function logReturn(Player $player, int $returnedDaysAgo, int $turnaroundDays): PostalMail
{
    return logMail($player, [
        'date_sent' => now()->subDays($returnedDaysAgo + $turnaroundDays),
        'returned_date' => now()->subDays($returnedDaysAgo),
    ]);
}

function logRts(Player $player, int $daysAgo): PostalMail
{
    return logMail($player, [
        'date_sent' => now()->subDays($daysAgo + 20),
        'returned_date' => null,
        'is_failed' => true,
        'updated_at' => now()->subDays($daysAgo),
    ]);
}

test('a consistent, fast recent signer scores 100', function () {
    $player = Player::factory()->create();
    logReturn($player, 5, 10);
    logReturn($player, 15, 10);
    logReturn($player, 25, 12);

    $confidence = app(TtmMomentumService::class)->scoreForPlayer($player);

    expect($confidence->score)->toBe(100)
        ->and($confidence->returnsLast90Days)->toBe(3)
        ->and($confidence->medianTurnaroundDays)->toBe(10.0)
        ->and($confidence->allTimeReturnRate)->toBe(100.0)
        ->and($confidence->badges())->toBe([TtmConfidence::HOT_STREAK])
        ->and($confidence->tier())->toBe('hot');
});

test('recent RTS logs carry a heavy penalty and warning badge', function () {
    $player = Player::factory()->create();
    logReturn($player, 10, 30);
    logRts($player, 30);

    $confidence = app(TtmMomentumService::class)->scoreForPlayer($player);

    // velocity 50 * 0.5 * (1/3) = 8.33, all-time 30 * 0.5 = 15, no speed bonus, −25 RTS
    expect($confidence->score)->toBe(0)
        ->and($confidence->rtsLast60Days)->toBe(1)
        ->and($confidence->badges())->toBe([TtmConfidence::RTS_WARNING]);
});

test('RTS logs older than 60 days are not penalized', function () {
    $player = Player::factory()->create();
    logReturn($player, 10, 30);
    logRts($player, 75);

    // velocity 8.33 + all-time 15, no penalty
    expect(app(TtmMomentumService::class)->scoreForPlayer($player)->score)->toBe(23);
});

test('older signers earn return-rate and speed credit but no velocity', function () {
    $player = Player::factory()->create();
    logReturn($player, 200, 14);
    logMail($player, ['date_sent' => now()->subDays(300), 'returned_date' => null]);

    // all-time 1 of 2 (stale pending counts) = 15, speed bonus 20
    $confidence = app(TtmMomentumService::class)->scoreForPlayer($player);

    expect($confidence->score)->toBe(35)
        ->and($confidence->returnsLast90Days)->toBe(0);
});

test('pending mail sent recently does not drag the return rate down', function () {
    $player = Player::factory()->create();
    logReturn($player, 200, 30);
    logMail($player, ['date_sent' => now()->subDays(10), 'returned_date' => null]);

    expect(app(TtmMomentumService::class)->scoreForPlayer($player)->allTimeReturnRate)->toBe(100.0);
});

test('a player with no history scores zero', function () {
    $player = Player::factory()->create();

    expect(app(TtmMomentumService::class)->scoreForPlayer($player)->score)->toBe(0);
});

test('most likely returns ranks active signers and can match my unsigned collection', function () {
    $user = User::factory()->create();
    $hot = Player::factory()->create(['name' => 'Hot Signer']);
    $warm = Player::factory()->create(['name' => 'Warm Signer']);
    $inactive = Player::factory()->create();

    collect([3, 15, 30])->each(fn ($days) => logReturn($hot, $days, 8));
    logReturn($warm, 50, 40);
    logReturn($inactive, 400, 10);

    UserCard::factory()->for($user)->unsigned()->create(['player_id' => $warm->id]);
    UserCard::factory()->for($user)->signed()->create(['player_id' => $hot->id]);

    $service = app(TtmMomentumService::class);

    $all = $service->getMostLikelyReturns($user);
    expect($all->pluck('player.id')->all())->toBe([$hot->id, $warm->id]);

    $mine = $service->getMostLikelyReturns($user, matchMyCollectionOnly: true);
    expect($mine->pluck('player.id')->all())->toBe([$warm->id])
        ->and($mine->first()['unsigned_cards_count'])->toBe(1);
});

test('recent returns feed lists returns and RTS logs newest first', function () {
    $player = Player::factory()->create();
    $older = logReturn($player, 5, 10);
    $rts = logRts($player, 1);

    $feed = app(TtmMomentumService::class)->getRecentReturnsFeed();

    expect($feed->pluck('mail.id')->all())->toBe([$rts->id, $older->id])
        ->and($feed->first()['status'])->toBe('rts')
        ->and($feed->last()['turnaround_days'])->toBe(10);
});
