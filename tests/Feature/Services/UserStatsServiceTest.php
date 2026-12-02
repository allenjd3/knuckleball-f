<?php

use App\Enums\FailureReason;
use App\Models\Feed;
use App\Models\Player;
use App\Models\PostalMail;
use App\Models\User;
use App\Services\UserStatsService;
use Illuminate\Support\Facades\Cache;

it('returns string dates, not Carbon objects, so they survive cache serialization', function () {
    $user = User::factory()->create();
    PostalMail::factory()->returned()->create(['user_id' => $user->id]);

    $stats = app(UserStatsService::class)->compute($user);

    expect($stats['first_send'])->toBeString();
    expect($stats['most_recent_return'])->toBeString();
});

it('caches the result and returns the same values on subsequent calls', function () {
    $user = User::factory()->create();
    PostalMail::factory()->returned()->create(['user_id' => $user->id]);

    $service = app(UserStatsService::class);
    $first = $service->compute($user);
    $second = $service->compute($user);

    expect($second)->toBe($first);
    expect(Cache::has("user_stats_{$user->id}"))->toBeTrue();
});

it('returns null dates when the user has no sends', function () {
    $user = User::factory()->create();

    $stats = app(UserStatsService::class)->compute($user);

    expect($stats['first_send'])->toBeNull();
    expect($stats['most_recent_return'])->toBeNull();
});

it('renders the profile page without error when stats contain date strings', function () {
    $user = User::factory()->create();
    PostalMail::factory()->returned()->create(['user_id' => $user->id]);

    $this->get(route('users.profile', $user))->assertOk();
});

it('renders the profile page without error when stats are served from cache with date strings', function () {
    $user = User::factory()->create();
    PostalMail::factory()->returned()->create(['user_id' => $user->id]);

    // Prime the cache
    app(UserStatsService::class)->compute($user);

    // Second request hits the cache
    $this->get(route('users.profile', $user))->assertOk();
});

it('finds the fastest and longest returns and favorite team for real players', function () {
    $user = User::factory()->create();
    $player = Player::factory()->create();
    PostalMail::factory()->for($user)->create([
        'signer_id' => $player->signer->id,
        'date_sent' => now()->subDays(30),
        'returned_date' => now()->subDays(25),
    ]);
    PostalMail::factory()->for($user)->create([
        'signer_id' => $player->signer->id,
        'date_sent' => now()->subDays(30),
        'returned_date' => now()->subDays(10),
    ]);

    $stats = app(UserStatsService::class)->compute($user);

    expect($stats['fastest_return'])->toMatchArray(['player_name' => $player->name, 'days' => 5])
        ->and($stats['longest_wait'])->toMatchArray(['player_name' => $player->name, 'days' => 20])
        ->and($stats['favorite_team'])->toBe($player->team->name);
});

it('leaves failed sends out of return stats', function () {
    $user = User::factory()->create();
    $player = Player::factory()->create();
    PostalMail::factory()->for($user)->create([
        'signer_id' => $player->signer->id,
        'date_sent' => now()->subDays(20),
        'returned_date' => now()->subDays(10),
    ]);
    PostalMail::factory()->for($user)->failed()->create([
        'signer_id' => $player->signer->id,
        'date_sent' => now()->subDays(30),
        'returned_date' => now()->subDays(1),
        'failure_reason' => FailureReason::ReturnedUnsigned,
    ]);

    $stats = app(UserStatsService::class)->compute($user);

    expect($stats)
        ->total_sends->toBe(2)
        ->total_returns->toBe(1)
        ->success_rate->toEqual(50)
        ->and($stats['fastest_return']['days'])->toBe(10)
        ->and($stats['longest_wait']['days'])->toBe(10)
        ->and($stats['most_recent_return'])->toStartWith(now()->subDays(10)->toDateString());
});

it('counts failures by reason, largest first', function () {
    $user = User::factory()->create();
    PostalMail::factory()->for($user)->returned()->create();
    PostalMail::factory()->for($user)->failed()->create(['failure_reason' => FailureReason::ReturnedUnsigned]);
    PostalMail::factory()->for($user)->failed()->count(2)->create(['failure_reason' => FailureReason::ReturnToSender]);
    PostalMail::factory()->for($user)->failed()->create(['failure_reason' => null]);

    $stats = app(UserStatsService::class)->compute($user);

    expect($stats['total_failures'])->toBe(4)
        ->and(array_key_first($stats['failures_by_reason']))->toBe('Return to sender (RTS)')
        ->and($stats['failures_by_reason'])->toEqual([
            'Return to sender (RTS)' => 2,
            'Returned unsigned' => 1,
            'Unlabeled' => 1,
        ]);
});

it('reports no failures when there are none', function () {
    $user = User::factory()->create();
    PostalMail::factory()->for($user)->returned()->create();

    $stats = app(UserStatsService::class)->compute($user);

    expect($stats)
        ->total_failures->toBe(0)
        ->failures_by_reason->toBe([]);
});

it('does not pick a failed send as the most reacted return', function () {
    $user = User::factory()->create();
    $failed = PostalMail::factory()->for($user)->failed()->create(['returned_date' => now()->subDay()]);
    $feed = Feed::factory()->create([
        'followable_id' => $user->id,
        'feedable_type' => PostalMail::class,
        'feedable_id' => $failed->id,
    ]);
    $feed->reactions()->create(['user_id' => User::factory()->create()->id, 'type' => 'fire']);

    expect(app(UserStatsService::class)->compute($user)['most_reacted_return'])->toBeNull();
});

it('shows failures on the profile stats card only when there are some', function () {
    $user = User::factory()->create();
    PostalMail::factory()->for($user)->failed()->count(2)->create(['failure_reason' => FailureReason::ReturnToSender]);
    $userWithoutFailures = User::factory()->create();
    PostalMail::factory()->for($userWithoutFailures)->returned()->create();

    $this->get(route('users.profile', $user))
        ->assertOk()
        ->assertSee('Failures')
        ->assertSee('2 Return to sender (RTS)');

    $this->get(route('users.profile', $userWithoutFailures))->assertOk();

    $this->blade('<x-stats-card :stats="$stats"><x-slot:header></x-slot:header></x-stats-card>', [
        'stats' => app(UserStatsService::class)->compute($userWithoutFailures),
    ])->assertDontSee('Failures');
});

it('summarizes failures as the top two reasons plus the rest as other', function () {
    $user = User::factory()->create();
    PostalMail::factory()->for($user)->failed()->count(3)->create(['failure_reason' => FailureReason::ReturnToSender]);
    PostalMail::factory()->for($user)->failed()->count(2)->create(['failure_reason' => FailureReason::Declined]);
    PostalMail::factory()->for($user)->failed()->create(['failure_reason' => FailureReason::ReturnedUnsigned]);
    PostalMail::factory()->for($user)->failed()->create(['failure_reason' => null]);

    expect(app(UserStatsService::class)->compute($user)['failures_summary'])
        ->toBe('3 Return to sender (RTS) · 2 Declined to sign · 2 other');
});

it('lists every reason when there are two or fewer', function () {
    $user = User::factory()->create();
    PostalMail::factory()->for($user)->failed()->count(2)->create(['failure_reason' => FailureReason::ReturnToSender]);
    PostalMail::factory()->for($user)->failed()->create(['failure_reason' => null]);

    expect(app(UserStatsService::class)->compute($user)['failures_summary'])
        ->toBe('2 Return to sender (RTS) · 1 Unlabeled');
});
