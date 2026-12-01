<?php

namespace App\Services;

use App\Enums\TtmStatus;
use App\Models\User;
use App\Models\UserCard;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Finds cards a member owns more than once (same set, number and parallel)
 * so the extras can become trade bait in one tap.
 */
class DuplicateCardService
{
    private const array KEEP_PRIORITY = [
        TtmStatus::Signed->value => 0,
        TtmStatus::Sent->value => 1,
        TtmStatus::Unsigned->value => 2,
        TtmStatus::Rts->value => 3,
    ];

    /**
     * @return Collection<int, array{keep: UserCard, spares: Collection<int, UserCard>}>
     */
    public function groupsFor(User $user): Collection
    {
        return $user->userCards()
            ->with(['player', 'cardSet'])
            ->whereNotNull('card_set_id')
            ->whereNotNull('card_number')
            ->get()
            ->groupBy(fn (UserCard $card) => $this->slotKey($card))
            ->filter(fn (Collection $cards) => $cards->count() > 1)
            ->map(function (Collection $cards) {
                $sorted = $cards->sortBy(fn (UserCard $card) => [self::KEEP_PRIORITY[$card->ttm_status->value], $card->id])->values();

                return ['keep' => $sorted->first(), 'spares' => $sorted->slice(1)->values()];
            })
            ->values();
    }

    /**
     * Spare copies that aren't listed yet.
     *
     * @return Collection<int, UserCard>
     */
    public function unlistedSpares(User $user): Collection
    {
        return $this->groupsFor($user)
            ->flatMap(fn (array $group) => $group['spares'])
            ->reject(fn (UserCard $card) => $card->is_for_sale_or_trade)
            ->values();
    }

    /**
     * List every unlisted spare for trade. Returns how many were listed.
     */
    public function listSparesForTrade(User $user): int
    {
        $spares = $this->unlistedSpares($user);

        DB::transaction(fn () => $spares->each(fn (UserCard $card) => $card->update([
            'is_for_sale_or_trade' => true,
            'trade_sale_note' => $card->trade_sale_note ?? 'Duplicate - open to trades',
        ])));

        return $spares->count();
    }

    /**
     * How many other copies of this exact card the owner already has.
     */
    public function otherCopiesCount(UserCard $card): int
    {
        if (! $card->card_set_id || ! $card->card_number) {
            return 0;
        }

        return UserCard::query()
            ->where('user_id', $card->user_id)
            ->where('card_set_id', $card->card_set_id)
            ->where('card_number', $card->card_number)
            ->where('parallel', $card->parallel)
            ->whereKeyNot($card->id)
            ->count();
    }

    private function slotKey(UserCard $card): string
    {
        return $card->card_set_id . '|' . strtolower(trim((string) $card->card_number)) . '|' . strtolower(trim($card->parallel ?: 'Base'));
    }
}
