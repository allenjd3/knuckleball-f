<?php

namespace App\Actions;

use App\Enums\SetEntryStatus;
use App\Enums\SetGoalType;
use App\Models\CardSet;
use App\Models\SetChecklistItem;
use App\Models\SetEntry;
use App\Models\User;
use App\Models\UserTrackedSet;
use Illuminate\Support\Facades\DB;

/**
 * Copies a set's checklist into a new private set. The copy starts blank:
 * nothing is marked signed and no one's cards come along. Owners can choose
 * to keep their own progress and notes.
 */
class DuplicateCardSet
{
    public function execute(CardSet $set, User $user, bool $keepProgress = false): CardSet
    {
        $keepProgress = $keepProgress && $set->user_id === $user->id;

        return DB::transaction(function () use ($set, $user, $keepProgress): CardSet {
            $copy = CardSet::create([
                'user_id' => $user->id,
                'name' => $set->name . ' (Copy)',
                'year' => $set->year,
                'manufacturer' => $set->manufacturer,
                'total_card_count' => $set->total_card_count,
                'description' => $set->description,
                'sport' => $set->sport,
                'is_public' => false,
            ]);

            $now = now();

            $set->checklistItems()->orderBy('id')->chunk(500, fn ($items) => SetChecklistItem::insert(
                $items->map(fn (SetChecklistItem $item): array => [
                    'card_set_id' => $copy->id,
                    'card_number' => $item->card_number,
                    'player_id' => $item->player_id,
                    'player_name_raw' => $item->player_name_raw,
                    'parallel' => $item->parallel,
                    'contributed_by_user_id' => $user->id,
                    'created_at' => $now,
                    'updated_at' => $now,
                ])->all()
            ));

            $set->entries()->orderBy('id')->chunk(500, fn ($entries) => SetEntry::insert(
                $entries->map(fn (SetEntry $entry): array => [
                    'set_id' => $copy->id,
                    'player_id' => $entry->player_id,
                    'card_number' => $entry->card_number,
                    'status' => $keepProgress ? $entry->status->value : SetEntryStatus::NeedIt->value,
                    'date_signed' => $keepProgress ? $entry->date_signed : null,
                    'notes' => $keepProgress ? $entry->notes : null,
                    'created_at' => $now,
                    'updated_at' => $now,
                ])->all()
            ));

            UserTrackedSet::create(['user_id' => $user->id, 'card_set_id' => $copy->id, 'goal_type' => SetGoalType::SignedTtm]);

            return $copy;
        });
    }
}
