<?php

namespace App\Services;

use App\Models\CardSet;
use App\Models\Category;
use App\Models\Player;
use App\Models\User;
use App\Services\CardIntelligence\Data\RecognizedCard;
use Illuminate\Support\Str;

/**
 * Adds a scanned player who isn't on Knuckleball yet as a draft for admins to
 * review, so it never goes public on a scan alone.
 */
class ScannedPlayerDraft
{
    private const MINIMUM_CONFIDENCE = 0.8;

    public function __construct(private LanguageFilter $language) {}

    public function create(RecognizedCard $card, User $scannedBy): ?Player
    {
        $name = $this->cleanName($card->playerName);

        if (! $name || ! $this->isTrustworthy($card)) {
            return null;
        }

        return Player::create([
            'name' => $name,
            'user_id' => $scannedBy->id,
            'published_at' => null,
            'scanned_at' => now(),
            'category_id' => $this->categoryFor($card->sport)?->id,
            'note' => $this->note($card, $scannedBy),
        ]);
    }

    private function isTrustworthy(RecognizedCard $card): bool
    {
        return ($card->confidence ?? 0) >= self::MINIMUM_CONFIDENCE
            && in_array($card->sport, CardSet::SPORTS, true);
    }

    /**
     * One person's name only: no team cards, checklists or offensive text.
     */
    private function cleanName(?string $name): ?string
    {
        $name = trim(preg_replace('/\s+/u', ' ', (string) $name) ?? '');

        $looksLikeOnePerson = preg_match("/^[\\p{L}][\\p{L}\\p{M}.'\\- ]{1,58}[\\p{L}.]$/u", $name) === 1
            && str_contains($name, ' ')
            && ! preg_match('/\b(?:team|checklist|leaders|league|card|cards|vs|and|&)\b/i', $name);

        return $looksLikeOnePerson && ! $this->language->isOffensive($name) ? $name : null;
    }

    /**
     * "baseball" matches Baseball, and "mma" matches Boxing / MMA.
     */
    private function categoryFor(?string $sport): ?Category
    {
        return Category::query()
            ->whereRaw('LOWER(name) = ?', [$sport])
            ->first()
            ?? Category::query()->whereRaw('LOWER(name) LIKE ?', ['%'.$sport.'%'])->orderBy('id')->first();
    }

    private function note(RecognizedCard $card, User $scannedBy): string
    {
        $details = collect([$card->year, $card->brand, $card->setName])->filter()->unique(fn ($part) => mb_strtolower((string) $part))->implode(' ');
        $number = $card->cardNumber ? " #{$card->cardNumber}" : '';
        $sport = Str::title((string) $card->sport);

        return "Added from a card scan by @{$scannedBy->handle}: {$details}{$number} ({$sport}). Check the category or add a team, then publish.";
    }
}
