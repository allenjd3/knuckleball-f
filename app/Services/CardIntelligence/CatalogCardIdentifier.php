<?php

namespace App\Services\CardIntelligence;

use App\Models\CatalogCard;
use Illuminate\Support\Collection;

/**
 * Identifies a card from the text the phone read off it, using only cards
 * already in Knuckleball's catalog. Answers only when exactly one card fits,
 * so anything uncertain still goes to the recognition providers.
 */
class CatalogCardIdentifier
{
    private const int MAX_NAME_WORDS = 4;

    /**
     * @param  array<int, string>  $lines
     */
    public function identify(array $lines): ?CatalogCard
    {
        if (! config('knuckleball.card_intelligence.catalog_matching')) {
            return null;
        }

        $lines = collect($lines)->map(fn ($line) => CatalogCard::normalize($line))->filter()->values();

        if ($lines->isEmpty()) {
            return null;
        }

        $candidates = CatalogCard::query()->whereIn('player_key', $this->possibleNames($lines))->limit(200)->get();

        if ($candidates->isEmpty()) {
            return null;
        }

        $text = ' ' . $lines->implode(' ') . ' ';
        $words = collect(preg_split('/[\s#]+/', $text) ?: [])->filter()->values();
        $numbers = $words->map(fn ($word) => CatalogCard::normalizeNumber($word))->filter()->unique();
        $years = $words->filter(fn ($word) => preg_match('/^(18[89]\d|19\d\d|20\d\d)$/', $word))->map(fn ($year) => (int) $year)->unique();

        $confirmed = $candidates->filter(function (CatalogCard $card) use ($text, $numbers, $years) {
            $numberMatches = filled($card->card_number) && $numbers->contains(CatalogCard::normalizeNumber($card->card_number));
            $yearMatches = $card->year && ($years->contains($card->year) || $years->contains($card->year - 1));
            $brandMatches = filled($card->brand) && str_contains($text, ' ' . CatalogCard::normalize($card->brand) . ' ');

            return $numberMatches && ($yearMatches || $brandMatches);
        });

        return $this->singleParallel($confirmed, $text);
    }

    /**
     * Every run of two to four words on a line, which is where a name can be.
     *
     * @param  Collection<int, string>  $lines
     * @return array<int, string>
     */
    private function possibleNames(Collection $lines): array
    {
        $names = [];

        foreach ($lines as $line) {
            $words = explode(' ', str_replace(['#', '-'], ' ', $line));
            $words = array_values(array_filter($words));

            for ($start = 0; $start < count($words); $start++) {
                for ($length = 2; $length <= self::MAX_NAME_WORDS && $start + $length <= count($words); $length++) {
                    $names[] = implode(' ', array_slice($words, $start, $length));
                }
            }
        }

        return array_slice(array_values(array_unique($names)), 0, 500);
    }

    /**
     * Parallels share a player and number, so the text has to name the parallel to pick one.
     *
     * @param  Collection<int, CatalogCard>  $cards
     */
    private function singleParallel(Collection $cards, string $text): ?CatalogCard
    {
        if ($cards->count() <= 1) {
            return $cards->first();
        }

        $named = $cards->filter(fn (CatalogCard $card) => mb_strtolower($card->parallel) !== 'base'
            && str_contains($text, ' ' . CatalogCard::normalize($card->parallel) . ' '));

        return $named->count() === 1 ? $named->first() : null;
    }
}
