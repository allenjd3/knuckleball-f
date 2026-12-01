<?php

namespace App\Services;

use App\Models\Address;
use App\Models\Player;
use App\Models\User;
use Illuminate\Support\Collection;

/**
 * Resolves the printable mailing addresses a member is allowed to see.
 */
class MailingAddressBook
{
    public const int MAX_PLAYERS = 60;

    /**
     * @param  array<int, int>  $playerIds
     * @return Collection<int, array{player: Player, lines: array<int, string>}>
     */
    public function forPlayers(User $user, array $playerIds): Collection
    {
        $ids = collect($playerIds)->map(fn ($id) => (int) $id)->filter()->unique()->take(self::MAX_PLAYERS);

        return Player::query()
            ->with('signer')
            ->whereIn('id', $ids)
            ->get()
            ->sortBy(fn (Player $player) => $ids->search($player->id))
            ->map(function (Player $player) use ($user) {
                $address = $player->address();

                if (! $address instanceof Address || $user->cannot('view', $address)) {
                    return null;
                }

                return ['player' => $player, 'lines' => $this->lines($player->name, $address)];
            })
            ->filter()
            ->values();
    }

    /**
     * @return array<int, string>
     */
    public function lines(string $name, Address $address): array
    {
        return array_values(array_filter([
            $name,
            $address->address_1,
            $address->address_2,
            trim("{$address->city}, {$address->state} {$address->postal_code}"),
        ]));
    }
}
