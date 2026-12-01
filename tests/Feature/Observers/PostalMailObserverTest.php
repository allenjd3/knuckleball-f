<?php

use App\Enums\TtmStatus;
use App\Jobs\NotifyWatchersOfReturnJob;
use App\Models\Pack;
use App\Models\Player;
use App\Models\PostalMail;
use App\Models\User;
use App\Models\UserCard;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;

test('logging a return marks my in-the-mail cards of that player as signed', function () {
    Queue::fake();
    $user = User::factory()->create();
    $player = Player::factory()->create();
    $sent = UserCard::factory()->for($user)->sent()->create(['player_id' => $player->id]);
    $unsigned = UserCard::factory()->for($user)->unsigned()->create(['player_id' => $player->id]);
    $someoneElses = UserCard::factory()->sent()->create(['player_id' => $player->id]);

    $mail = PostalMail::factory()->for($user)->unReturned()->create(['signer_id' => $player->signer->id]);
    $mail->update(['returned_date' => now()]);

    expect($sent->fresh()->ttm_status)->toBe(TtmStatus::Signed)
        ->and($sent->fresh()->returned_at)->not->toBeNull()
        ->and($unsigned->fresh()->ttm_status)->toBe(TtmStatus::Unsigned)
        ->and($someoneElses->fresh()->ttm_status)->toBe(TtmStatus::Sent);

    Queue::assertPushed(NotifyWatchersOfReturnJob::class, fn ($job) => $job->postalMailId === $mail->id);
});

test('a failed return marks in-the-mail cards as RTS without notifying watchers', function () {
    Queue::fake();
    $user = User::factory()->create();
    $player = Player::factory()->create();
    $sent = UserCard::factory()->for($user)->sent()->create(['player_id' => $player->id]);

    $mail = PostalMail::factory()->for($user)->unReturned()->create(['signer_id' => $player->signer->id]);
    $mail->fail();

    expect($sent->fresh()->ttm_status)->toBe(TtmStatus::Rts);
    Queue::assertNotPushed(NotifyWatchersOfReturnJob::class);
});

test('pro watchers get an expo push when a player returns', function () {
    Http::fake();
    $returner = User::factory()->create(['name' => 'Raul']);
    $player = Player::factory()->create(['name' => 'Hot Signer']);

    $watcher = User::factory()->create(['pro_expires_at' => now()->addMonth(), 'expo_push_token' => 'ExponentPushToken[watch]']);
    $watcher->watchlist()->attach($player);

    $packOwner = User::factory()->create(['pro_expires_at' => now()->addMonth(), 'expo_push_token' => 'ExponentPushToken[pack]']);
    Pack::factory()->for($packOwner)->create()->players()->attach($player);

    $collector = User::factory()->create(['pro_expires_at' => now()->addMonth(), 'expo_push_token' => 'ExponentPushToken[cards]']);
    UserCard::factory()->for($collector)->unsigned()->create(['player_id' => $player->id]);

    $freeWatcher = User::factory()->create(['expo_push_token' => 'ExponentPushToken[free]']);
    $freeWatcher->watchlist()->attach($player);

    $unrelatedPro = User::factory()->create(['pro_expires_at' => now()->addMonth(), 'expo_push_token' => 'ExponentPushToken[other]']);
    Pack::factory()->for($unrelatedPro)->create();

    $returner->update(['pro_expires_at' => now()->addMonth(), 'expo_push_token' => 'ExponentPushToken[self]']);
    $returner->watchlist()->attach($player);

    PostalMail::factory()->for($returner)->create([
        'signer_id' => $player->signer->id, 'date_sent' => now()->subDays(12), 'returned_date' => now(),
    ]);

    Http::assertSent(function ($request) {
        $tokens = collect($request->data())->pluck('to')->sort()->values()->all();

        return $tokens === ['ExponentPushToken[cards]', 'ExponentPushToken[pack]', 'ExponentPushToken[watch]']
            && $request->data()[0]['body'] === 'Raul just got a return from Hot Signer in 12 days.';
    });
});
