<?php

namespace App\Livewire;

use App\Enums\CollectionItemType;
use App\Enums\TtmStatus;
use App\Exceptions\MarketplaceException;
use App\Filament\Imports\PostalMailImporter;
use App\Forms\Schema\CollectionItemForm;
use App\Models\CardSet;
use App\Models\Feed;
use App\Models\Pack;
use App\Models\Player;
use App\Models\PostalMail;
use App\Models\User;
use App\Models\UserCard;
use App\Models\UserSnapshot;
use App\Models\UserTrackedSet;
use App\Notifications\NewFollower;
use App\Services\CardIntelligence\Data\SetProgress;
use App\Services\DuplicateCardService;
use App\Services\MarketplaceService;
use App\Services\SetProgressService;
use App\Services\UserStatsService;
use Filament\Actions\Action;
use Filament\Actions\Concerns\InteractsWithActions;
use Filament\Actions\Contracts\HasActions;
use Filament\Actions\ImportAction;
use Filament\Forms\Components\FileUpload;
use Filament\Forms\Components\Placeholder;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Forms\Concerns\InteractsWithForms;
use Filament\Forms\Contracts\HasForms;
use Filament\Notifications\Notification;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\Utilities\Get;
use Illuminate\Support\Collection;
use Livewire\Attributes\Computed;
use Livewire\Attributes\On;
use Livewire\Attributes\Url;
use Livewire\Component;
use Livewire\WithPagination;

class UserProfile extends Component implements HasActions, HasForms
{
    use InteractsWithActions;
    use InteractsWithForms;
    use WithPagination;

    public const array TABS = ['activity', 'sent', 'returns', 'stats', 'collection', 'packs'];

    public const array CARD_FILTERS = ['all', 'unsigned', 'sent', 'signed', 'for_sale'];

    public string $userSlug;

    #[Url]
    public string $tab = 'activity';

    #[Url(as: 'view')]
    public string $collectionView = 'cards';

    #[Url(as: 'type')]
    public string $itemFilter = 'all';

    #[Url(as: 'cards')]
    public string $cardFilter = 'all';

    #[Url(as: 'location')]
    public string $storageFilter = '';

    #[Url(as: 'q')]
    public string $returnsSearch = '';

    public ?int $openSetId = null;

    public function mount(string $user): void
    {
        $this->userSlug = $user;

        if (! in_array($this->tab, self::TABS, true)) {
            $this->tab = 'activity';
        }
    }

    public function updatedCardFilter(): void
    {
        if (! in_array($this->cardFilter, self::CARD_FILTERS, true)) {
            $this->cardFilter = 'all';
        }

        $this->resetPage('cardsPage');
    }

    public function setItemFilter(string $filter): void
    {
        $this->itemFilter = $filter;
        $this->resetPage('cardsPage');
    }

    public function updatedStorageFilter(): void
    {
        $this->resetPage('cardsPage');
    }

    #[Computed]
    public function sentMail()
    {
        return $this->user->postalMails()
            ->with('signer.signable.media')
            ->whereNull('returned_date')
            ->where('is_failed', false)
            ->orderByDesc('date_sent')
            ->simplePaginate(20, pageName: 'sentPage');
    }

    #[Computed]
    public function returnedMail()
    {
        $search = trim($this->returnsSearch);

        return $this->user->postalMails()
            ->with('signer.signable.media')
            ->where(fn ($query) => $query->whereNotNull('returned_date')->orWhere('is_failed', true))
            ->when($search !== '', fn ($query) => $query->whereHas('signer', fn ($signer) => $signer
                ->whereHasMorph('signable', [Player::class], fn ($player) => $player->where('name', 'like', "%{$search}%"))))
            ->orderByRaw('COALESCE(returned_date, updated_at) DESC')
            ->simplePaginate(20, pageName: 'returnsPage');
    }

    #[Computed]
    public function collectionCards()
    {
        return $this->user->userCards()
            ->visibleTo(auth()->user())
            ->whereIn('item_type', (CollectionItemType::filters()[$this->itemFilter] ?? CollectionItemType::filters()['all'])['types'])
            ->with(['player', 'cardSet'])
            ->when($this->cardFilter === 'for_sale', fn ($query) => $query->where('is_for_sale_or_trade', true))
            ->when(
                in_array($this->cardFilter, ['unsigned', 'sent', 'signed'], true),
                fn ($query) => $query->where('ttm_status', $this->cardFilter)
            )
            ->when($this->isOwner && $this->storageFilter !== '', fn ($query) => $query->where('storage_location', $this->storageFilter))
            ->latest('id')
            ->simplePaginate(24, pageName: 'cardsPage');
    }

    #[Computed]
    public function storageLocations()
    {
        if (! $this->isOwner) {
            return collect();
        }

        return $this->user->userCards()
            ->whereNotNull('storage_location')
            ->distinct()
            ->orderBy('storage_location')
            ->pluck('storage_location');
    }

    /**
     * Favorite returns the member pinned to the top of their profile.
     */
    #[Computed]
    public function pinnedReturns()
    {
        return $this->user->postalMails()
            ->with(['signer.signable.media', 'cards.media'])
            ->whereNotNull('pinned_at')
            ->orderBy('pinned_at')
            ->limit(PostalMail::MAX_PINNED)
            ->get();
    }

    #[Computed]
    public function returnsCount(): int
    {
        return $this->user->postalMails()
            ->where(fn ($query) => $query->whereNotNull('returned_date')->orWhere('is_failed', true))
            ->count();
    }

    public function togglePin(int $mailId): void
    {
        abort_unless($this->isOwner, 403);

        $mail = $this->user->postalMails()->findOrFail($mailId);

        if ($mail->pinned_at) {
            $mail->setPinned(false);
        } elseif (! $mail->isSuccessfulReturn()) {
            $this->dispatch('notify', message: 'Only successful returns can be pinned.');

            return;
        } elseif ($this->user->postalMails()->whereNotNull('pinned_at')->count() >= PostalMail::MAX_PINNED) {
            $this->dispatch('notify', message: 'You can pin up to ' . PostalMail::MAX_PINNED . ' returns. Unpin one first.');

            return;
        } else {
            $mail->setPinned(true);
        }

        unset($this->pinnedReturns, $this->returnedMail);
    }

    public function updatedReturnsSearch(): void
    {
        $this->resetPage('returnsPage');
    }

    /**
     * @return Collection<int, array{set: CardSet, tracked: UserTrackedSet, progress: SetProgress}>
     */
    #[Computed]
    public function trackedSets()
    {
        return app(SetProgressService::class)->trackedSetsFor($this->user, publicOnly: ! $this->isOwner);
    }

    /**
     * @return array{signed: int, sets_in_progress: int, ready_to_mail: int, completion: int}
     */
    #[Computed]
    public function collectionSummary(): array
    {
        $counts = $this->user->userCards()
            ->tradingCards()
            ->selectRaw('ttm_status, count(*) as aggregate')
            ->groupBy('ttm_status')
            ->pluck('aggregate', 'ttm_status');

        $sets = $this->trackedSets;

        return [
            'signed' => (int) ($counts[TtmStatus::Signed->value] ?? 0),
            'sets_in_progress' => $sets->filter(fn ($row) => $row['progress']->completionPercentage() < 100)->count(),
            'ready_to_mail' => (int) ($counts[TtmStatus::Unsigned->value] ?? 0),
            'completion' => $sets->isEmpty() ? 0 : (int) round($sets->avg(fn ($row) => $row['progress']->completionPercentage())),
        ];
    }

    /**
     * Spare copies of cards the owner has more than once, not yet listed.
     */
    #[Computed]
    public function unlistedDuplicates()
    {
        return $this->isOwner ? app(DuplicateCardService::class)->unlistedSpares($this->user) : collect();
    }

    public function listDuplicatesForTrade(DuplicateCardService $duplicates): void
    {
        abort_unless($this->isOwner, 403);

        $listed = $duplicates->listSparesForTrade($this->user);
        unset($this->unlistedDuplicates);
        $this->refreshCollection();

        $this->dispatch('notify', message: "Listed {$listed} duplicate " . str('card')->plural($listed) . ' for trade.');
    }

    public function copyPack(int $packId): void
    {
        abort_unless(auth()->check(), 403);

        $pack = Pack::with(['players', 'items'])->findOrFail($packId);
        abort_unless(auth()->user()->can('copy', $pack), 403);

        $copy = $pack->copyFor(auth()->user());

        $this->redirect($copy->path());
    }

    public function toggleSet(int $setId): void
    {
        $this->openSetId = $this->openSetId === $setId ? null : $setId;
    }

    public function advanceCardStatus(int $cardId): void
    {
        $card = $this->ownedCard($cardId);

        $card->transitionTo(match ($card->ttm_status) {
            TtmStatus::Unsigned, TtmStatus::Rts => TtmStatus::Sent,
            TtmStatus::Sent => TtmStatus::Signed,
            TtmStatus::Signed => TtmStatus::Signed,
        });

        $this->refreshCollection();
    }

    #[On('collection-updated')]
    public function refreshAfterAdding(): void
    {
        $this->refreshCollection();
    }

    public function editStoryAction(): Action
    {
        return Action::make('editStory')
            ->modalHeading('Story in the Ink')
            ->modalWidth('md')
            ->modalSubmitActionLabel('Save')
            ->fillForm(fn (array $arguments): array => [
                'story_note' => $this->ownedCard((int) ($arguments['card'] ?? 0))->story_note,
            ])
            ->schema([CollectionItemForm::storyNote()])
            ->action(function (array $data, array $arguments): void {
                $this->ownedCard((int) ($arguments['card'] ?? 0))->update(['story_note' => $data['story_note'] ?? null]);
                $this->refreshCollection();
            });
    }

    public function deleteItemAction(): Action
    {
        return Action::make('deleteItem')
            ->modalHeading('Remove this item?')
            ->requiresConfirmation()
            ->color('danger')
            ->action(function (array $arguments): void {
                $this->ownedCard((int) ($arguments['card'] ?? 0))->delete();
                $this->refreshCollection();
            });
    }

    public function listForSaleAction(): Action
    {
        return Action::make('listForSale')
            ->modalHeading(fn (array $arguments) => $this->user->userCards()->find($arguments['card'] ?? null)?->is_for_sale_or_trade
                ? 'Edit listing'
                : 'List for sale or trade')
            ->modalDescription('Pro members\' listings appear on the player\'s page under "Available from Members".')
            ->modalWidth('md')
            ->modalSubmitActionLabel('Save listing')
            ->fillForm(function (array $arguments) {
                $card = $this->user->userCards()->find($arguments['card'] ?? null);

                return [
                    'is_for_sale_or_trade' => true,
                    'asking_price' => $card?->asking_price,
                    'trade_sale_note' => $card?->trade_sale_note,
                ];
            })
            ->schema([
                Toggle::make('is_for_sale_or_trade')
                    ->label('Listed for sale or trade')
                    ->live(),
                TextInput::make('asking_price')
                    ->label('Asking price')
                    ->prefix('$')
                    ->numeric()
                    ->minValue(0)
                    ->maxValue(999999.99)
                    ->step(0.01)
                    ->helperText('Leave blank for trade only.')
                    ->visible(fn (Get $get) => (bool) $get('is_for_sale_or_trade')),
                TextInput::make('trade_sale_note')
                    ->label('Note')
                    ->placeholder('e.g. Open to Orioles trades')
                    ->maxLength(255)
                    ->visible(fn (Get $get) => (bool) $get('is_for_sale_or_trade')),
            ])
            ->action(function (array $data, array $arguments) {
                $card = $this->ownedCard((int) ($arguments['card'] ?? 0));
                $listed = (bool) ($data['is_for_sale_or_trade'] ?? false);

                $card->update([
                    'is_for_sale_or_trade' => $listed,
                    'asking_price' => $listed && filled($data['asking_price'] ?? null) ? $data['asking_price'] : null,
                    'trade_sale_note' => $listed ? ($data['trade_sale_note'] ?? null) : null,
                ]);

                $this->refreshCollection();
            });
    }

    public function render()
    {
        return view('livewire.user-profile');
    }

    #[Computed]
    public function user(): User
    {
        return User::where('slug', $this->userSlug)
            ->withCount('following', 'followers')
            ->firstOrFail();
    }

    #[Computed]
    public function feeds()
    {
        return Feed::query()
            ->where(fn ($q) => $q
                ->where('followable_id', $this->user->id)
                ->orWhereHas('mentions', fn ($q) => $q->where('user_id', $this->user->id))
            )
            ->orderByDesc('created_at')
            ->simplePaginate();
    }

    #[Computed]
    public function packs()
    {
        $ownProfile = auth()->id() === $this->user->id;
        $isAdmin = auth()->user()?->isSuperAdmin();

        return Pack::where('user_id', $this->user->id)
            ->when(! $ownProfile && ! $isAdmin, fn ($q) => $q->where('is_public', true))
            ->withCount(['players', 'items'])
            ->latest()
            ->get();
    }

    #[Computed]
    public function sets()
    {
        $ownProfile = auth()->id() === $this->user->id;
        $isAdmin = auth()->user()?->isSuperAdmin();

        return CardSet::personal()
            ->where('user_id', $this->user->id)
            ->when(! $ownProfile && ! $isAdmin, fn ($q) => $q->where('is_public', true))
            ->withCount('entries')
            ->latest()
            ->get();
    }

    #[Computed]
    public function stats(): array
    {
        return app(UserStatsService::class)->compute($this->user);
    }

    #[Computed]
    public function snapshots()
    {
        return UserSnapshot::where('user_id', $this->user->id)
            ->orderByDesc('year')
            ->get();
    }

    #[Computed]
    public function isOwner(): bool
    {
        return auth()->id() === $this->user->id;
    }

    #[Computed]
    public function isFollowing(): bool
    {
        return auth()->user()?->following()->where('users.id', $this->user->id)->exists() ?? false;
    }

    public function follow(): void
    {
        abort_unless(auth()->check(), 403);

        auth()->user()->follow($this->user);
        $this->user->notify(new NewFollower(auth()->user()));
        unset($this->user, $this->isFollowing);
    }

    public function messageMember(MarketplaceService $marketplace): void
    {
        abort_unless(auth()->check() && ! $this->isOwner, 403);

        try {
            $this->redirect($marketplace->conversationWith(auth()->user(), $this->user)->path());
        } catch (MarketplaceException $exception) {
            Notification::make()->title($exception->getMessage())->warning()->send();
        }
    }

    public function unfollow(): void
    {
        abort_unless(auth()->check(), 403);

        auth()->user()->unfollow($this->user);
        unset($this->user, $this->isFollowing);
    }

    public function followersAction(): Action
    {
        return Action::make('followers')
            ->label('Followers')
            ->modalHeading('Followers')
            ->modalContent(fn () => view('user-follow-list', ['users' => $this->user->followers()->orderBy('name')->get()]))
            ->modalWidth('md')
            ->modalSubmitAction(false)
            ->modalCancelActionLabel('Close');
    }

    public function followingAction(): Action
    {
        return Action::make('following')
            ->label('Following')
            ->modalHeading('Following')
            ->modalContent(fn () => view('user-follow-list', ['users' => $this->user->following()->orderBy('name')->get()]))
            ->modalWidth('md')
            ->modalSubmitAction(false)
            ->modalCancelActionLabel('Close');
    }

    public function changeHandleAction(): Action
    {
        return Action::make('changeHandle')
            ->label('Change Handle')
            ->visible(fn () => $this->isOwner)
            ->modalHeading('Change Your Handle')
            ->modalDescription(function () {
                $changedAt = $this->user->handle_changed_at;
                if ($changedAt && $changedAt->gt(now()->subDays(30))) {
                    $available = $changedAt->addDays(30)->diffForHumans();

                    return "You can change your handle again {$available}.";
                }

                return 'Your handle is used in your profile URL and @mentions. You can change it once every 30 days.';
            })
            ->fillForm(fn () => ['handle' => $this->user->handle])
            ->schema([
                Placeholder::make('current')
                    ->label('Current handle')
                    ->content(fn () => '@' . $this->user->handle),
                TextInput::make('handle')
                    ->label('New handle')
                    ->prefix('@')
                    ->required()
                    ->minLength(3)
                    ->maxLength(30)
                    ->regex('/^[a-zA-Z0-9_]+$/')
                    ->helperText('Letters, numbers and underscores only.')
                    ->unique('users', 'handle', ignorable: $this->user),
            ])
            ->action(function (array $data) {
                $changedAt = $this->user->handle_changed_at;

                if ($changedAt && $changedAt->gt(now()->subDays(30))) {
                    $this->notify('danger', 'You can\'t change your handle yet.');

                    return;
                }

                $newHandle = $data['handle'];
                $newSlug = str($newHandle)->slug('-');

                // Ensure slug is unique (append suffix if taken by another user)
                $slug = $newSlug;
                $i = 2;
                while (User::where('slug', $slug)->where('id', '!=', $this->user->id)->exists()) {
                    $slug = $newSlug . '-' . $i++;
                }

                $this->user->update([
                    'handle' => $newHandle,
                    'slug' => $slug,
                    'handle_changed_at' => now(),
                ]);

                $this->userSlug = $slug;
                unset($this->user);

                return redirect()->route('users.profile', ['user' => $slug]);
            });
    }

    #[Computed]
    public function watchlist()
    {
        if (! $this->isOwner) {
            return collect();
        }

        return $this->user->watchlist()->with(['media'])->get();
    }

    public function removeFromWatchlist(int $playerId): void
    {
        abort_unless($this->isOwner, 403);

        auth()->user()->watchlist()->detach($playerId);
        unset($this->watchlist);
    }

    public function importReturnsAction(): ImportAction
    {
        return ImportAction::make('importReturns')
            ->importer(PostalMailImporter::class)
            ->label('Import Returns')
            ->visible(fn () => $this->isOwner)
            ->modalDescription(
                'Bring in your existing TTM history from a spreadsheet. Columns: player_name and date_sent '
                . '(required); returned_date, item (e.g. "Card", default), manufacturer/series/year/number/variation, '
                . 'and comment (all optional). If a player isn\'t already on Knuckleball, we\'ll create a draft for '
                . 'it and an admin will review it before it appears publicly. Multiple rows for the same player and '
                . 'date are combined into one return with multiple cards, and rows matching a return and card '
                . 'you\'ve already logged are skipped as duplicates.'
            );
    }

    public function editProfileAction(): Action
    {
        return Action::make('editProfile')
            ->label('Edit Profile')
            ->visible(fn () => $this->isOwner)
            ->fillForm(fn () => [
                'name' => $this->user->name,
                'bio' => $this->user->bio,
                'cover_photo' => $this->user->cover_photo,
                'zip_code' => $this->user->zip_code,
                'radius' => $this->user->radius ?? 50,
                'card_show_alerts' => (bool) $this->user->card_show_alerts,
            ])
            ->schema([
                TextInput::make('name')->required()->maxLength(255),
                Textarea::make('bio')->nullable()->maxLength(500)->rows(3)->label('Bio'),
                FileUpload::make('cover_photo')
                    ->label('Cover Photo')
                    ->image()
                    ->directory('covers')
                    ->visibility('public')
                    ->maxSize(10240)
                    ->helperText('Max 10MB. JPG or PNG recommended.')
                    ->nullable(),
                Section::make('Location & Alerts')
                    ->description('Used to notify you about signings and shows near you.')
                    ->schema([
                        TextInput::make('zip_code')
                            ->label('Zip / Postal Code')
                            ->nullable()
                            ->maxLength(10),
                        Select::make('radius')
                            ->label('Alert radius')
                            ->options([25 => '25 miles', 50 => '50 miles', 100 => '100 miles', 200 => '200 miles'])
                            ->default(50),
                        Toggle::make('card_show_alerts')
                            ->label('Card show alerts')
                            ->helperText('Get notified when a card show is posted near you.'),
                    ]),
            ])
            ->action(function (array $data) {
                abort_unless($this->isOwner, 403);

                $this->user->update([
                    'name' => $data['name'],
                    'bio' => $data['bio'],
                    'cover_photo' => $data['cover_photo'] ?? $this->user->cover_photo,
                    'zip_code' => $data['zip_code'] ?: null,
                    'radius' => $data['radius'] ?? 50,
                    'card_show_alerts' => $data['card_show_alerts'] ?? false,
                ]);
                unset($this->user);
            });
    }

    private function ownedCard(int $cardId): UserCard
    {
        abort_unless($this->isOwner, 403);

        return $this->user->userCards()->findOrFail($cardId);
    }

    private function refreshCollection(): void
    {
        unset($this->collectionCards, $this->collectionSummary, $this->trackedSets);
    }
}
