<?php

namespace App\Livewire;

use App\Enums\TtmStatus;
use App\Models\Player;
use App\Services\MailingAddressBook;
use Illuminate\Support\Collection;
use Livewire\Attributes\Computed;
use Livewire\Component;

/**
 * Knuckleball Pro: pick players and print TTM envelopes, SASEs and labels.
 */
class PrintMail extends Component
{
    /**
     * @var array<int, int>
     */
    public array $selected = [];

    public string $search = '';

    public string $mailing_name = '';

    public string $mailing_address_1 = '';

    public string $mailing_address_2 = '';

    public string $mailing_city = '';

    public string $mailing_state = '';

    public string $mailing_postal_code = '';

    public bool $returnAddressSaved = false;

    public function mount(): void
    {
        $user = auth()->user();

        foreach (['mailing_name', 'mailing_address_1', 'mailing_address_2', 'mailing_city', 'mailing_state', 'mailing_postal_code'] as $field) {
            $this->{$field} = (string) $user->{$field};
        }

        $this->mailing_name = $this->mailing_name ?: $user->name;
    }

    public function saveReturnAddress(): void
    {
        $data = $this->validate([
            'mailing_name' => ['required', 'string', 'max:255'],
            'mailing_address_1' => ['required', 'string', 'max:255'],
            'mailing_address_2' => ['nullable', 'string', 'max:255'],
            'mailing_city' => ['required', 'string', 'max:255'],
            'mailing_state' => ['required', 'string', 'max:50'],
            'mailing_postal_code' => ['required', 'string', 'max:20'],
        ], [
            'mailing_address_1.required' => 'Enter your street address.',
            'mailing_postal_code.required' => 'Enter your ZIP / postal code.',
        ]);

        auth()->user()->forceFill($data)->save();
        $this->returnAddressSaved = true;
    }

    /**
     * Players the member is likely mailing: unsigned cards ready to mail, plus their watchlist.
     *
     * @return Collection<int, Player>
     */
    #[Computed]
    public function suggestions(): Collection
    {
        $user = auth()->user();

        $readyToMail = Player::query()
            ->whereIn('id', $user->userCards()->where('ttm_status', TtmStatus::Unsigned->value)->whereNotNull('player_id')->select('player_id'))
            ->orderBy('last_name')
            ->limit(30)
            ->get();

        return $readyToMail->concat($user->watchlist()->orderBy('last_name')->limit(30)->get())->unique('id')->values();
    }

    /**
     * @return Collection<int, Player>
     */
    #[Computed]
    public function searchResults(): Collection
    {
        if (mb_strlen(trim($this->search)) < 2) {
            return collect();
        }

        return Player::query()
            ->whereNotNull('published_at')
            ->where('name', 'like', '%' . trim($this->search) . '%')
            ->orderBy('last_name')
            ->limit(10)
            ->get();
    }

    /**
     * @return Collection<int, array{player: Player, lines: array<int, string>}>
     */
    #[Computed]
    public function selectedAddresses(): Collection
    {
        return app(MailingAddressBook::class)->forPlayers(auth()->user(), $this->selected);
    }

    #[Computed]
    public function missingAddressCount(): int
    {
        return count($this->selected) - $this->selectedAddresses->count();
    }

    public function toggle(int $playerId): void
    {
        if (in_array($playerId, $this->selected, true)) {
            $this->selected = array_values(array_diff($this->selected, [$playerId]));
        } elseif (count($this->selected) < MailingAddressBook::MAX_PLAYERS) {
            $this->selected[] = $playerId;
        }

        unset($this->selectedAddresses, $this->missingAddressCount);
    }

    public function selectAllSuggestions(): void
    {
        $this->selected = array_values(array_unique(array_slice(
            array_merge($this->selected, $this->suggestions->pluck('id')->all()),
            0,
            MailingAddressBook::MAX_PLAYERS,
        )));

        unset($this->selectedAddresses, $this->missingAddressCount);
    }

    public function clearSelection(): void
    {
        $this->selected = [];
        unset($this->selectedAddresses, $this->missingAddressCount);
    }

    public function printUrl(string $format): string
    {
        return route('print.mail', [
            'format' => $format,
            'players' => $this->selectedAddresses->pluck('player.id')->implode(','),
        ]);
    }

    public function render()
    {
        return view('livewire.print-mail');
    }
}
