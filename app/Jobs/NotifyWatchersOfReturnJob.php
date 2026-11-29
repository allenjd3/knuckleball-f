<?php

namespace App\Jobs;

use App\Enums\TtmStatus;
use App\Models\Player;
use App\Models\PostalMail;
use App\Models\User;
use App\Services\ExpoPushService;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Foundation\Queue\Queueable;

/**
 * Pushes a "just returned" alert to Pro members who have the player on
 * their watchlist, in one of their packs, or sitting unsigned in My Collection.
 */
class NotifyWatchersOfReturnJob implements ShouldQueue
{
    use Queueable;

    public function __construct(public int $postalMailId) {}

    public function handle(ExpoPushService $push): void
    {
        $mail = PostalMail::with(['user', 'signer.signable'])->find($this->postalMailId);
        $player = $mail?->signer?->signable;

        if (! $mail || ! $mail->returned_date || $mail->is_failed || ! $player instanceof Player) {
            return;
        }

        $turnaround = $mail->date_sent ? (int) $mail->date_sent->diffInDays($mail->returned_date) : null;
        $body = $turnaround !== null
            ? "{$mail->user->name} just got a return from {$player->name} in {$turnaround} days."
            : "{$mail->user->name} just got a return from {$player->name}.";

        $this->watchersQuery($player->id, $mail->user_id)
            ->chunkById(500, function ($watchers) use ($push, $player, $body, $mail) {
                $push->send(
                    $watchers->pluck('expo_push_token')->all(),
                    "🔥 {$player->name} is signing",
                    $body,
                    ['type' => 'ttm_return', 'player_id' => $player->id, 'player_slug' => $player->slug, 'postal_mail_id' => $mail->id],
                );
            });
    }

    public function watchersQuery(int $playerId, int $exceptUserId): Builder
    {
        return User::query()
            ->pro()
            ->whereNotNull('expo_push_token')
            ->whereKeyNot($exceptUserId)
            ->where(fn (Builder $query) => $query
                ->whereHas('watchlist', fn (Builder $q) => $q->where('players.id', $playerId))
                ->orWhereHas('packs', fn (Builder $q) => $q->where(fn (Builder $pack) => $pack
                    ->whereHas('players', fn (Builder $p) => $p->where('players.id', $playerId))
                    ->orWhereHas('items', fn (Builder $i) => $i->where('player_id', $playerId))))
                ->orWhereHas('userCards', fn (Builder $q) => $q
                    ->where('player_id', $playerId)
                    ->where('ttm_status', TtmStatus::Unsigned->value)))
            ->select(['id', 'expo_push_token']);
    }
}
