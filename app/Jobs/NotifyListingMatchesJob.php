<?php

namespace App\Jobs;

use App\Models\User;
use App\Models\UserCard;
use App\Notifications\ListingMatchesYourList;
use App\Services\ExpoPushService;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Foundation\Queue\Queueable;

/**
 * When a card is listed, tell members hunting that player: on a want list,
 * in one of their packs, or on their watchlist.
 */
class NotifyListingMatchesJob implements ShouldQueue
{
    use Queueable;

    public function __construct(public int $userCardId) {}

    public function handle(ExpoPushService $push): void
    {
        $card = UserCard::with(['player', 'user', 'cardSet'])->find($this->userCardId);

        if (! $card?->is_for_sale_or_trade || ! $card->player_id || ! $card->user?->isPro()) {
            return;
        }

        $price = $card->asking_price ? '$' . number_format((float) $card->asking_price, 2) : 'trade';

        $this->interestedUsers($card)->chunkById(200, function ($users) use ($card, $push, $price) {
            foreach ($users as $user) {
                $user->notify(new ListingMatchesYourList($card, 'It matches one of your lists.'));
            }

            $push->send(
                $users->pluck('expo_push_token')->filter()->values()->all(),
                "{$card->displayName()} is available",
                "Listed for {$price} by @{$card->user->handle}",
                ['type' => 'listing_match', 'user_card_id' => $card->id, 'player_slug' => $card->player->slug],
            );
        });
    }

    public function interestedUsers(UserCard $card): Builder
    {
        $playerId = $card->player_id;

        return User::query()
            ->whereKeyNot($card->user_id)
            ->where(fn (Builder $query) => $query
                ->whereHas('wantLists', fn (Builder $q) => $q->whereHas('players', fn (Builder $p) => $p->where('players.id', $playerId)))
                ->orWhereHas('watchlist', fn (Builder $q) => $q->where('players.id', $playerId))
                ->orWhereHas('packs', fn (Builder $q) => $q->where(fn (Builder $pack) => $pack
                    ->whereHas('players', fn (Builder $p) => $p->where('players.id', $playerId))
                    ->orWhereHas('items', fn (Builder $i) => $i->where('player_id', $playerId)))))
            ->select(['id', 'expo_push_token']);
    }
}
