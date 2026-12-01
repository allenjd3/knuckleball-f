<?php

namespace App\Services;

use App\Enums\SetGoalType;
use App\Enums\TtmStatus;
use App\Models\CardSet;
use App\Models\SetChecklistItem;
use App\Models\User;
use App\Models\UserCard;
use App\Models\UserTrackedSet;
use App\Services\CardIntelligence\Data\SetProgress;
use Illuminate\Support\Collection;

/**
 * Lights up checklist slots in "My Sets" from the cards in "My Collection".
 * A slot takes the furthest-along status of any matching card:
 * signed > in transit > owned (unsigned / RTS) > missing.
 */
class SetProgressService
{
    private const array STATUS_RANK = [
        SetProgress::MISSING => 0,
        SetProgress::OWNED => 1,
        SetProgress::IN_TRANSIT => 2,
        SetProgress::SIGNED => 3,
    ];

    public function progressFor(User $user, CardSet $set, SetGoalType $goalType = SetGoalType::SignedTtm): SetProgress
    {
        $set->loadMissing('checklistItems.player');

        $cardStatuses = $this->cardStatusesBySlot($user, $set->id);

        $slots = $set->checklistItems
            ->sortBy(fn (SetChecklistItem $item) => [(int) $item->card_number ?: PHP_INT_MAX, $item->card_number, $item->parallel])
            ->map(fn (SetChecklistItem $item) => [
                'checklist_item_id' => $item->id,
                'card_number' => $item->card_number,
                'parallel' => $item->parallel,
                'player_id' => $item->player_id,
                'player_name' => $item->player?->name ?? $item->player_name_raw,
                'status' => $cardStatuses->get($item->slotKey(), SetProgress::MISSING),
            ])
            ->values();

        $countedStatuses = $slots->isNotEmpty()
            ? $slots->pluck('status')
            : $cardStatuses->values();

        $total = max($slots->count(), (int) $set->total_card_count, $countedStatuses->count());

        return new SetProgress(
            cardSetId: $set->id,
            total: $total,
            signed: $countedStatuses->filter(fn ($status) => $status === SetProgress::SIGNED)->count(),
            inTransit: $countedStatuses->filter(fn ($status) => $status === SetProgress::IN_TRANSIT)->count(),
            owned: $countedStatuses->filter(fn ($status) => $status === SetProgress::OWNED)->count(),
            goalType: $goalType,
            slots: $slots->all(),
        );
    }

    /**
     * Progress for every set the user tracks.
     *
     * @return Collection<int, array{set: CardSet, tracked: UserTrackedSet, progress: SetProgress}>
     */
    public function trackedSetsFor(User $user, bool $publicOnly = false): Collection
    {
        return $user->trackedSets()
            ->when($publicOnly, fn ($query) => $query->where('is_public', true))
            ->with('cardSet.checklistItems.player')
            ->latest()
            ->get()
            ->filter(fn ($tracked) => $tracked->cardSet)
            ->map(fn ($tracked) => [
                'set' => $tracked->cardSet,
                'tracked' => $tracked,
                'progress' => $this->progressFor($user, $tracked->cardSet, $tracked->goal_type),
            ])
            ->values();
    }

    /**
     * @return Collection<string, string> slot key => slot status
     */
    private function cardStatusesBySlot(User $user, int $cardSetId): Collection
    {
        return UserCard::query()
            ->where('user_id', $user->id)
            ->tradingCards()
            ->where('card_set_id', $cardSetId)
            ->whereNotNull('card_number')
            ->get(['card_number', 'parallel', 'ttm_status'])
            ->groupBy(fn (UserCard $card) => SetChecklistItem::makeSlotKey($card->card_number, $card->parallel))
            ->map(fn (Collection $cards) => $cards
                ->map(fn (UserCard $card) => $this->slotStatusFor($card->ttm_status))
                ->sortByDesc(fn (string $status) => self::STATUS_RANK[$status])
                ->first());
    }

    private function slotStatusFor(TtmStatus $status): string
    {
        return match ($status) {
            TtmStatus::Signed => SetProgress::SIGNED,
            TtmStatus::Sent => SetProgress::IN_TRANSIT,
            TtmStatus::Unsigned, TtmStatus::Rts => SetProgress::OWNED,
        };
    }
}
