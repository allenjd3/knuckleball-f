<?php

namespace App\Services;

use App\Models\CardSet;
use App\Models\Player;
use App\Models\SetChecklistItem;
use App\Models\User;
use App\Services\CardIntelligence\Data\RecognizedCard;

/**
 * Maps recognized (or hand-entered) card details onto Knuckleball's player
 * profiles and the card set catalog.
 */
class CardCatalogMatcher
{
    public function matchPlayer(?string $playerName): ?Player
    {
        $name = trim((string) $playerName);

        if ($name === '') {
            return null;
        }

        return Player::query()
            ->whereRaw("REPLACE(LOWER(TRIM(name)), '.', '') = ?", [str_replace('.', '', mb_strtolower(preg_replace('/\s+/u', ' ', $name) ?? $name))])
            ->orderByRaw('published_at IS NULL')
            ->orderBy('id')
            ->first();
    }

    /**
     * Find the set by provider id first, then by year/brand/name, creating a
     * catalog entry when it's new to Knuckleball.
     */
    public function resolveSet(RecognizedCard $card, User $discoveredBy, ?Player $player = null): ?CardSet
    {
        if (! $card->hasSet()) {
            return null;
        }

        $sport = $card->sport ?? $this->playerSport($player);

        if ($card->externalSetId && $set = CardSet::where('external_set_id', $card->externalSetId)->first()) {
            return $this->fillMissing($set, $card->year, $sport);
        }

        $normalizedId = CardSet::normalizedExternalId($card->year, $card->brand, $card->setName, $sport);

        $existing = CardSet::query()
            ->whereNotNull('external_set_id')
            ->where(fn ($query) => $query
                ->where('external_set_id', $normalizedId)
                ->orWhere(fn ($match) => $match
                    ->where('year', $card->year)
                    ->whereRaw('LOWER(name) = ?', [mb_strtolower($card->setName)])
                    ->whereRaw('LOWER(COALESCE(manufacturer, \'\')) = ?', [mb_strtolower((string) $card->brand)])))
            ->when($sport, fn ($query) => $query->where(fn ($match) => $match->where('sport', $sport)->orWhereNull('sport')))
            ->orderByRaw('sport IS NULL')
            ->first();

        if ($existing) {
            return $this->fillMissing($existing, $card->year, $sport);
        }

        return CardSet::create([
            'user_id' => $discoveredBy->id,
            'name' => $card->setName,
            'year' => $card->year,
            'manufacturer' => $card->brand,
            'sport' => $sport,
            'external_set_id' => $card->externalSetId ?? $normalizedId,
            'is_public' => true,
        ]);
    }

    /**
     * Ensure the checklist has a slot for this card so it lights up in My Sets.
     */
    public function ensureChecklistSlot(CardSet $set, string $cardNumber, string $parallel, ?Player $player, ?string $playerNameRaw, User $contributor): SetChecklistItem
    {
        return SetChecklistItem::firstOrCreate(
            ['card_set_id' => $set->id, 'card_number' => $cardNumber, 'parallel' => $parallel ?: 'Base'],
            [
                'player_id' => $player?->id,
                'player_name_raw' => $player?->name ?? $playerNameRaw ?? 'Unknown',
                'contributed_by_user_id' => $contributor->id,
            ],
        );
    }

    /**
     * Learn details a set is missing, never replacing what's already there.
     */
    private function fillMissing(CardSet $set, ?int $year, ?string $sport): CardSet
    {
        $missing = array_filter([
            'year' => $set->year === null ? $year : null,
            'sport' => $set->sport === null ? $sport : null,
        ]);

        if ($missing !== []) {
            $set->update($missing);
        }

        return $set;
    }

    private function playerSport(?Player $player): ?string
    {
        $category = mb_strtolower((string) ($player?->team?->category ?? $player?->category)?->name);

        return in_array($category, CardSet::SPORTS, true) ? $category : null;
    }
}
