<?php

namespace App\Models;

use App\Services\CardIntelligence\Data\CardPriceQuote;
use App\Services\CardIntelligence\Data\RecognizedCard;
use Database\Factories\CatalogCardFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Str;

/**
 * Knuckleball's own record of every card members have scanned, so repeat
 * cards can be identified and priced without calling the providers again.
 */
class CatalogCard extends Model
{
    /** @use HasFactory<CatalogCardFactory> */
    use HasFactory;

    public const string PROVIDER = 'knuckleball';

    protected $guarded = [];

    /**
     * Lowercase ASCII words only, so "Ken Griffey Jr." and "KEN GRIFFEY JR" match.
     */
    public static function normalize(?string $text): string
    {
        $ascii = mb_strtolower(Str::ascii((string) $text));
        $ascii = str_replace(['.', "'"], '', $ascii);

        return trim(preg_replace('/\s+/', ' ', preg_replace('/[^a-z0-9#\- ]+/', ' ', $ascii) ?? '') ?? '');
    }

    public static function normalizeNumber(?string $number): string
    {
        return ltrim(str_replace(['#', ' '], '', mb_strtolower((string) $number)), '0');
    }

    public static function lookupKeyFor(RecognizedCard $card): string
    {
        return implode('|', [
            $card->year,
            static::normalize($card->brand),
            static::normalize($card->setName),
            static::normalizeNumber($card->cardNumber),
            static::normalize($card->parallel),
            static::normalize($card->playerName),
        ]);
    }

    public static function findFor(RecognizedCard $card): ?self
    {
        return blank($card->playerName) ? null : static::firstWhere('lookup_key', static::lookupKeyFor($card));
    }

    /**
     * Remember a scanned card, filling in anything the catalog didn't know yet.
     * Pass a price only when it was just fetched, so a reused one never looks fresh.
     */
    public static function recordScan(RecognizedCard $card, ?CardPriceQuote $price, ?Player $player, ?CardSet $set, ?string $imagePath, ?self $known = null): ?self
    {
        if (blank($card->playerName)) {
            return null;
        }

        $catalogCard = $known ?? static::firstOrNew(['lookup_key' => static::lookupKeyFor($card)]);

        $catalogCard->fill(array_filter([
            'player_id' => $catalogCard->player_id ?? $player?->id,
            'player_name' => $catalogCard->player_name ?? $card->playerName,
            'player_key' => $catalogCard->player_key ?? static::normalize($card->playerName),
            'card_set_id' => $catalogCard->card_set_id ?? $set?->id,
            'year' => $catalogCard->year ?? $card->year,
            'brand' => $catalogCard->brand ?? $card->brand,
            'set_name' => $catalogCard->set_name ?? $card->setName,
            'sport' => $catalogCard->sport ?? $card->sport,
            'card_number' => $catalogCard->card_number ?? $card->cardNumber,
            'parallel' => $card->parallel,
            'rarity_label' => $catalogCard->rarity_label ?? $card->rarityLabel,
            'provider' => $catalogCard->provider ?? $card->provider,
            'external_set_id' => $catalogCard->external_set_id ?? $card->externalSetId,
            'external_card_id' => $catalogCard->external_card_id ?? $card->externalCardId,
            'external_parallel_id' => $catalogCard->external_parallel_id ?? $card->externalParallelId,
            'image_path' => $catalogCard->image_path ?? $imagePath,
        ], fn ($value) => $value !== null));

        if ($price) {
            $catalogCard->price_quote = get_object_vars($price);
            $catalogCard->priced_at = now();
        }

        $catalogCard->scans_count++;
        $catalogCard->last_scanned_at = now();

        if ($card->provider === static::PROVIDER) {
            $catalogCard->catalog_hits_count++;
        }

        $catalogCard->save();

        return $catalogCard;
    }

    public function hasFreshPrice(): bool
    {
        return $this->price_quote !== null
            && $this->priced_at?->gt(now()->subDays((int) config('knuckleball.card_intelligence.catalog_price_days')));
    }

    public function toPriceQuote(): ?CardPriceQuote
    {
        return $this->price_quote ? new CardPriceQuote(...$this->price_quote) : null;
    }

    public function toRecognizedCard(): RecognizedCard
    {
        return new RecognizedCard(
            playerName: $this->player_name,
            year: $this->year,
            brand: $this->brand,
            setName: $this->set_name,
            externalSetId: $this->external_set_id,
            cardNumber: $this->card_number,
            parallel: $this->parallel,
            rarityLabel: $this->rarity_label,
            confidence: 0.95,
            provider: static::PROVIDER,
            externalCardId: $this->external_card_id,
            externalParallelId: $this->external_parallel_id,
            sport: $this->sport,
        );
    }

    public function player(): BelongsTo
    {
        return $this->belongsTo(Player::class);
    }

    public function cardSet(): BelongsTo
    {
        return $this->belongsTo(CardSet::class);
    }

    protected function casts(): array
    {
        return [
            'price_quote' => 'array',
            'priced_at' => 'datetime',
            'last_scanned_at' => 'datetime',
            'year' => 'integer',
        ];
    }
}
