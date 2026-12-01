<?php

namespace App\Actions;

use App\Enums\CollectionItemType;
use App\Enums\SetGoalType;
use App\Enums\TtmStatus;
use App\Enums\UserCardSource;
use App\Models\CardSet;
use App\Models\Player;
use App\Models\User;
use App\Models\UserCard;
use App\Models\UserTrackedSet;
use App\Services\CardCatalogMatcher;
use App\Services\CardIntelligence\Data\RecognizedCard;
use Illuminate\Support\Facades\DB;

class AddUserCard
{
    public function __construct(private CardCatalogMatcher $matcher) {}

    /**
     * @param  array<string, mixed>  $data
     */
    public function execute(User $user, array $data): UserCard
    {
        return DB::transaction(function () use ($user, $data): UserCard {
            $itemType = CollectionItemType::tryFrom($data['item_type'] ?? '') ?? CollectionItemType::Card;
            $isTradingCard = $itemType === CollectionItemType::Card;
            $player = $this->player($data, $isTradingCard);
            $parallel = $data['parallel'] ?? 'Base';
            $set = $isTradingCard ? $this->set($user, $data, $player, $parallel) : null;

            if ($set && ($data['auto_add_to_set'] ?? true)) {
                $this->fileIntoSet($user, $set, $data, $parallel, $player);
            }

            $status = TtmStatus::tryFrom($data['ttm_status'] ?? '') ?? TtmStatus::Unsigned;

            return $user->userCards()->create([
                'item_type' => $itemType,
                'story_note' => $data['story_note'] ?? null,
                'is_custom_private' => ! $isTradingCard && (bool) ($data['is_custom_private'] ?? true),
                'player_id' => $player?->id,
                'player_name_raw' => $data['player_name'] ?? $player?->name,
                'card_set_id' => $set?->id,
                'card_number' => $data['card_number'] ?? null,
                'parallel' => $parallel,
                'rarity_label' => $data['rarity_label'] ?? null,
                'source' => UserCardSource::Manual,
                'ttm_status' => $status,
                'storage_location' => $data['storage_location'] ?? null,
                'is_featured' => (bool) ($data['is_featured'] ?? false),
                'is_for_sale_or_trade' => (bool) ($data['is_for_sale_or_trade'] ?? false),
                'trade_sale_note' => $data['trade_sale_note'] ?? null,
                'asking_price' => $data['asking_price'] ?? null,
                'estimated_raw_value' => $data['estimated_raw_value'] ?? null,
                'front_image_path' => $data['front_image_path'] ?? null,
                'back_image_path' => $data['back_image_path'] ?? null,
                'sent_at' => $status === TtmStatus::Sent ? now() : null,
                'returned_at' => in_array($status, [TtmStatus::Signed, TtmStatus::Rts], true) ? now() : null,
            ]);
        });
    }

    /**
     * Only trading cards are matched by name. A patch or business card keeps
     * its typed title unless a signer was chosen explicitly.
     *
     * @param  array<string, mixed>  $data
     */
    private function player(array $data, bool $isTradingCard): ?Player
    {
        if (isset($data['player_id'])) {
            return Player::find($data['player_id']);
        }

        return $isTradingCard ? $this->matcher->matchPlayer($data['player_name'] ?? null) : null;
    }

    /**
     * @param  array<string, mixed>  $data
     */
    private function set(User $user, array $data, ?Player $player, string $parallel): ?CardSet
    {
        if (isset($data['card_set_id'])) {
            return CardSet::find($data['card_set_id']);
        }

        return $this->matcher->resolveSet(new RecognizedCard(
            playerName: $data['player_name'] ?? $player?->name,
            year: isset($data['year']) ? (int) $data['year'] : null,
            brand: $data['brand'] ?? null,
            setName: $data['set_name'] ?? null,
            cardNumber: $data['card_number'] ?? null,
            parallel: $parallel,
            provider: 'manual',
        ), $user);
    }

    /**
     * @param  array<string, mixed>  $data
     */
    private function fileIntoSet(User $user, CardSet $set, array $data, string $parallel, ?Player $player): void
    {
        if (! empty($data['card_number']) && $user->can('contribute', $set)) {
            $this->matcher->ensureChecklistSlot($set, $data['card_number'], $parallel, $player, $data['player_name'] ?? null, $user);
        }

        UserTrackedSet::firstOrCreate(
            ['user_id' => $user->id, 'card_set_id' => $set->id],
            ['goal_type' => SetGoalType::SignedTtm],
        );
    }
}
