<div class="max-w-5xl mx-auto pb-16">

    {{-- Cover + Avatar --}}
    <div class="relative">
        <div class="h-48 md:h-56 bg-gray-200 overflow-hidden">
            @if ($this->user->cover_photo)
                <img src="{{ Storage::url($this->user->cover_photo) }}" class="w-full h-full object-cover" alt="Cover" />
            @else
                <div class="w-full h-full bg-gradient-to-br from-gray-200 to-gray-300"></div>
            @endif
        </div>
        <div class="absolute bottom-0 left-6 translate-y-1/2">
            <div class="size-24 rounded-full ring-4 ring-white overflow-hidden bg-gray-100">
                <img src="{{ $this->user->profile_photo_url }}" alt="{{ $this->user->name }}" class="w-full h-full object-cover" />
            </div>
        </div>
    </div>

    {{-- Profile info --}}
    <div class="pt-16 pb-4 px-6 flex items-start justify-between gap-4">
        <div>
            <h1 class="text-2xl font-bold">{{ $this->user->name }}</h1>
            <p class="text-gray-500 text-sm">{{ '@' . $this->user->handle }} · Joined {{ $this->user->created_at?->format('M Y') }}</p>
            <div class="flex items-center gap-3 mt-1 text-sm">
                <button wire:click="mountAction('followers')" class="text-gray-700 hover:underline">
                    <span class="font-semibold">{{ $this->user->followers_count }}</span> Followers
                </button>
                <button wire:click="mountAction('following')" class="text-gray-700 hover:underline">
                    <span class="font-semibold">{{ $this->user->following_count }}</span> Following
                </button>
            </div>
            @php $reputation = $this->user->marketplaceReputation(); @endphp
            @if ($reputation->completedDeals > 0)
                <p class="text-xs text-gray-500 mt-1">Marketplace: {{ $reputation->label() }}</p>
            @endif
            @if ($this->user->bio)
                <p class="mt-2 text-gray-700 text-sm max-w-md">{{ $this->user->bio }}</p>
            @endif
        </div>
        <div class="flex items-center gap-2 shrink-0 mt-1">
            @if ($this->isOwner)
                {{ $this->editProfile }}
                {{ $this->changeHandle }}
                {{ $this->importReturns }}
            @elseif (auth()->check())
                <button wire:click="messageMember" class="px-4 py-1.5 text-sm border border-gray-300 rounded-lg hover:bg-gray-50">Message</button>
                @if ($this->isFollowing)
                    <button wire:click="unfollow" class="px-4 py-1.5 text-sm border border-gray-300 rounded-lg hover:bg-gray-50">Unfollow</button>
                @else
                    <button wire:click="follow" class="px-4 py-1.5 text-sm bg-gray-900 text-white rounded-lg hover:bg-gray-700">Follow</button>
                @endif
            @endif
        </div>
    </div>

    @php
        $tabLabels = ['activity' => 'Activity', 'sent' => 'Sent Mail', 'returns' => 'Returns', 'stats' => 'Stats', 'collection' => 'My Collection', 'packs' => 'My Packs'];
        $tabCounts = ['returns' => $this->returnsCount];
    @endphp

    {{-- Pinned returns --}}
    @if ($this->pinnedReturns->isNotEmpty() || $this->isOwner)
        <div class="px-4 mt-6">
            <div class="flex items-center justify-between mb-3">
                <h2 class="text-sm uppercase tracking-widest text-gray-500 font-medium">Pinned Returns</h2>
                @if ($this->isOwner)
                    <button type="button" @click="$wire.set('tab', 'returns')" class="text-sm underline text-gray-500 hover:text-gray-700">
                        {{ $this->pinnedReturns->isEmpty() ? 'Pin a return' : 'Manage' }}
                    </button>
                @endif
            </div>
            @if ($this->pinnedReturns->isEmpty())
                <p class="text-sm text-gray-400">Pin up to {{ \App\Models\PostalMail::MAX_PINNED }} favorite returns from your Returns tab to show them off here.</p>
            @else
                <div class="grid grid-cols-3 md:grid-cols-6 gap-3">
                    @foreach ($this->pinnedReturns as $pinned)
                        @php $pinnedPlayer = $pinned->signer?->signable; $pinnedPhoto = $pinned->showcasePhotoPath(); @endphp
                        <a href="{{ route('returns.show', $pinned) }}" wire:key="pinned-{{ $pinned->id }}" class="group block">
                            <div class="aspect-[2/3] rounded-lg overflow-hidden bg-gray-100 group-hover:opacity-90 transition-opacity">
                                @if ($pinnedPhoto)
                                    <img src="{{ Storage::url($pinnedPhoto) }}" alt="{{ $pinnedPlayer?->name }} return" class="w-full h-full object-cover" />
                                @else
                                    <div class="flex flex-col items-center justify-center h-full text-gray-400 p-2 text-center gap-1">
                                        <x-heroicon-o-envelope-open class="size-6" />
                                        <span class="text-xs leading-tight">{{ $pinnedPlayer?->name }}</span>
                                    </div>
                                @endif
                            </div>
                            <p class="text-xs font-medium truncate mt-1.5">{{ $pinnedPlayer?->name ?? 'Unknown signer' }}</p>
                            <p class="text-xs text-gray-400">
                                @if ($pinned->date_sent && $pinned->returned_date)
                                    {{ (int) $pinned->date_sent->diffInDays($pinned->returned_date) }} days · {{ $pinned->returned_date->format('M Y') }}
                                @else
                                    {{ $pinned->returned_date?->format('M j, Y') }}
                                @endif
                            </p>
                        </a>
                    @endforeach
                </div>
            @endif
        </div>
    @endif

    {{-- Tabs --}}
    <div x-data="{ tab: $wire.entangle('tab') }" class="mt-6">

        {{-- Tab nav --}}
        <div class="sticky top-0 z-10 bg-white border-b border-gray-200 px-4">
            <nav class="flex gap-6 overflow-x-auto" aria-label="Profile sections">
                @foreach ($tabLabels as $key => $label)
                    <button
                        type="button"
                        wire:key="profile-tab-{{ $key }}"
                        @click="tab = '{{ $key }}'"
                        :class="tab === '{{ $key }}'
                            ? 'border-b-2 border-[#CB504B] text-[#CB504B] font-semibold'
                            : 'border-b-2 border-transparent text-gray-400 hover:text-gray-600'"
                        class="py-3 text-sm whitespace-nowrap transition-colors -mb-px">
                        {{ $label }}
                        @if (isset($tabCounts[$key]))
                            <span class="ml-0.5 text-xs text-gray-400">{{ number_format($tabCounts[$key]) }}</span>
                        @endif
                    </button>
                @endforeach
            </nav>
        </div>

        {{-- Activity tab --}}
        <div x-show="tab === 'activity'" x-cloak class="px-4 pt-6 pb-16 flex flex-col gap-3">
            @forelse ($this->feeds as $feed)
                <x-dynamic-component :component="$feed->componentName()" :$feed />
            @empty
                <p class="text-gray-400 text-sm text-center py-8">No activity yet.</p>
            @endforelse
            {{ $this->feeds->links() }}
        </div>

        {{-- Sent Mail tab --}}
        <div x-show="tab === 'sent'" x-cloak class="px-4 pt-6 pb-16">
            @forelse ($this->sentMail as $mail)
                @php $mailPlayer = $mail->signer?->signable; @endphp
                <div wire:key="sent-{{ $mail->id }}" class="flex items-center gap-3 bg-white border border-gray-100 rounded-xl p-3 mb-2">
                    <div class="size-9 rounded-full overflow-hidden bg-gray-100 shrink-0 flex items-center justify-center">
                        @if ($mailPlayer?->media?->url)
                            <img src="{{ Storage::url($mailPlayer->media->url) }}" alt="" class="w-full h-full object-cover" />
                        @else
                            <x-heroicon-o-envelope class="size-4 text-gray-300" />
                        @endif
                    </div>
                    <div class="flex-1 min-w-0">
                        <a href="{{ $mailPlayer?->path() ?? '#' }}" class="font-medium text-sm text-gray-900 hover:underline truncate block">{{ $mailPlayer?->name ?? 'Unknown signer' }}</a>
                        <p class="text-xs text-gray-500">Sent {{ $mail->date_sent?->format('M j, Y') ?? '—' }}</p>
                    </div>
                    <span class="inline-flex items-center gap-1 text-xs font-medium bg-amber-50 text-amber-700 border border-amber-200 rounded-full px-2 py-0.5 shrink-0">
                        <x-heroicon-s-clock class="size-3" />
                        {{ $mail->date_sent ? (int) $mail->date_sent->diffInDays(now()) . ' days out' : 'Pending' }}
                    </span>
                </div>
            @empty
                <p class="text-gray-400 text-sm text-center py-8">No mail out right now.</p>
            @endforelse
            {{ $this->sentMail->links() }}
        </div>

        {{-- Returns tab --}}
        <div x-show="tab === 'returns'" x-cloak class="px-4 pt-6 pb-16">
            <div class="mb-4">
                <label for="returns-search" class="sr-only">Search returns</label>
                <div class="relative">
                    <x-heroicon-o-magnifying-glass class="size-4 text-gray-400 absolute left-3 top-1/2 -translate-y-1/2" />
                    <input id="returns-search" type="search" wire:model.live.debounce.300ms="returnsSearch" placeholder="Search returns by player"
                           class="w-full rounded-lg border border-gray-200 pl-9 pr-3 py-2 text-sm" />
                </div>
                @if ($this->isOwner)
                    <p class="text-xs text-gray-400 mt-2">Pin up to {{ \App\Models\PostalMail::MAX_PINNED }} favorites to the top of your profile.</p>
                @endif
            </div>
            @forelse ($this->returnedMail as $mail)
                @php $mailPlayer = $mail->signer?->signable; @endphp
                <div wire:key="return-{{ $mail->id }}" class="flex items-center gap-3 bg-white border border-gray-100 rounded-xl p-3 mb-2 hover:border-gray-300 transition-colors">
                    <a href="{{ route('returns.show', $mail) }}" class="flex items-center gap-3 flex-1 min-w-0">
                        <div class="size-9 rounded-full overflow-hidden bg-gray-100 shrink-0 flex items-center justify-center">
                            @if ($mailPlayer?->media?->url)
                                <img src="{{ Storage::url($mailPlayer->media->url) }}" alt="" class="w-full h-full object-cover" />
                            @else
                                <x-heroicon-o-user class="size-4 text-gray-300" />
                            @endif
                        </div>
                        <div class="flex-1 min-w-0">
                            <p class="font-medium text-sm text-gray-900 truncate">{{ $mailPlayer?->name ?? 'Unknown signer' }}</p>
                            <p class="text-xs text-gray-500">
                                Sent {{ $mail->date_sent?->format('M j, Y') ?? '—' }}
                                @if ($mail->returned_date) · Back {{ $mail->returned_date->format('M j, Y') }} @endif
                                @if ($mail->returned_date && $mail->date_sent) · {{ (int) $mail->date_sent->diffInDays($mail->returned_date) }} days @endif
                            </p>
                        </div>
                        @if ($mail->is_failed)
                            <span class="inline-flex items-center gap-1 text-xs font-semibold text-red-500 shrink-0">
                                <x-heroicon-o-x-circle class="size-3.5" /> Failed
                            </span>
                        @else
                            <span class="inline-flex items-center gap-1 text-xs font-medium bg-green-50 text-green-700 border border-green-200 rounded-full px-2 py-0.5 shrink-0">
                                <x-heroicon-s-check-circle class="size-3" /> Returned
                            </span>
                        @endif
                    </a>
                    @if ($this->isOwner && ! $mail->is_failed)
                        <button type="button" wire:click="togglePin({{ $mail->id }})"
                                title="{{ $mail->pinned_at ? 'Unpin from profile' : 'Pin to profile' }}"
                                aria-label="{{ $mail->pinned_at ? 'Unpin' : 'Pin' }} {{ $mailPlayer?->name }} return"
                                class="shrink-0 rounded-full p-1.5 {{ $mail->pinned_at ? 'text-[#D93C3F]' : 'text-gray-300 hover:text-gray-500' }}">
                            @if ($mail->pinned_at)
                                <x-heroicon-s-bookmark class="size-4" />
                            @else
                                <x-heroicon-o-bookmark class="size-4" />
                            @endif
                        </button>
                    @endif
                </div>
            @empty
                <p class="text-gray-400 text-sm text-center py-8">{{ $returnsSearch !== '' ? 'No returns match that search.' : 'No returns logged yet.' }}</p>
            @endforelse
            {{ $this->returnedMail->links() }}
        </div>

        {{-- Stats tab --}}
        <div x-show="tab === 'stats'" x-cloak class="px-4 pt-6 pb-16 space-y-8">
            <x-stats-card :stats="$this->stats">
                <x-slot:header>
                    <p class="text-xs font-bold uppercase tracking-widest">All-Time Stats</p>
                    <a href="{{ route('users.snapshot', [$this->user, now()->year]) }}"
                       class="bg-white rounded-full px-5 py-2 text-xs font-black uppercase tracking-widest hover:bg-white/90 transition-colors shrink-0"
                       style="color:#D93C3F;">
                        Share Snapshot ↗
                    </a>
                </x-slot:header>
            </x-stats-card>

            @if ($this->snapshots->isNotEmpty())
                <div>
                    <h2 class="text-sm uppercase tracking-widest text-gray-500 font-medium mb-3">Snapshots</h2>
                    <div class="flex gap-3 overflow-x-auto pb-2">
                        @foreach ($this->snapshots as $snapshot)
                            <a href="{{ route('users.snapshot', [$this->user, $snapshot->year]) }}"
                               wire:key="snapshot-{{ $snapshot->id }}"
                               class="shrink-0 bg-gray-950 text-white rounded-xl p-4 w-36 hover:opacity-80 transition-opacity">
                                <p class="text-3xl font-black">{{ $snapshot->year }}</p>
                                <p class="text-xs text-gray-400 mt-1">{{ data_get($snapshot->data, 'total_sends', 0) }} sends</p>
                                <p class="text-xs text-gray-400">{{ data_get($snapshot->data, 'success_rate', 0) }}% success</p>
                            </a>
                        @endforeach
                    </div>
                </div>
            @endif
        </div>

        {{-- My Collection tab --}}
        <div x-show="tab === 'collection'" x-cloak class="px-4 pt-6 pb-16 space-y-6">
            @php $summary = $this->collectionSummary; @endphp

            {{-- Summary strip --}}
            <div class="grid grid-cols-2 sm:grid-cols-4 gap-3">
                @foreach ([
                    ['label' => 'Signed Cards', 'value' => $summary['signed']],
                    ['label' => 'Sets in Progress', 'value' => $summary['sets_in_progress']],
                    ['label' => 'Ready to Mail', 'value' => $summary['ready_to_mail']],
                    ['label' => 'Completion', 'value' => $summary['completion'] . '%'],
                ] as $stat)
                    <div class="bg-white border border-gray-100 rounded-2xl p-4">
                        <p class="text-2xl font-black tabular-nums text-gray-900">{{ $stat['value'] }}</p>
                        <p class="text-[10px] font-bold uppercase tracking-widest text-gray-400 mt-1">{{ $stat['label'] }}</p>
                    </div>
                @endforeach
            </div>

            {{-- Duplicate trade bait --}}
            @if ($this->unlistedDuplicates->isNotEmpty())
                <div class="bg-white border border-gray-100 rounded-2xl p-4 flex flex-wrap items-center justify-between gap-3">
                    <div class="min-w-0">
                        <p class="text-sm font-semibold text-gray-900">
                            You have {{ $this->unlistedDuplicates->count() }} duplicate {{ Str::plural('card', $this->unlistedDuplicates->count()) }}
                        </p>
                        <p class="text-xs text-gray-500 truncate">
                            {{ $this->unlistedDuplicates->take(3)->map(fn ($card) => $card->displayName() . ($card->card_number ? ' #' . $card->card_number : ''))->join(', ') }}@if ($this->unlistedDuplicates->count() > 3) and more @endif.
                            We'll keep your best copy of each.
                        </p>
                    </div>
                    <button type="button" wire:click="listDuplicatesForTrade" class="px-3 py-1.5 text-sm font-semibold text-white rounded-lg shrink-0" style="background-color:#D93C3F;">
                        List extras for trade
                    </button>
                </div>
            @endif

            {{-- View toggle --}}
            <div class="flex flex-wrap items-center justify-between gap-3">
                <div class="inline-flex rounded-lg border border-gray-200 p-0.5 bg-gray-50" role="tablist">
                    <button type="button" wire:click="$set('collectionView', 'cards')"
                            class="px-3 py-1.5 text-sm rounded-md {{ $collectionView === 'cards' ? 'bg-white shadow-sm font-semibold text-gray-900' : 'text-gray-500' }}">
                        All Cards
                    </button>
                    <button type="button" wire:click="$set('collectionView', 'sets')"
                            class="px-3 py-1.5 text-sm rounded-md {{ $collectionView === 'sets' ? 'bg-white shadow-sm font-semibold text-gray-900' : 'text-gray-500' }}">
                        My Sets
                    </button>
                </div>
                @if ($this->isOwner)
                    <div class="flex items-center gap-2">
                        <a href="{{ route('collection.export') }}"
                           class="inline-flex items-center gap-1.5 text-sm font-medium border border-gray-300 rounded-lg px-3 py-1.5 hover:bg-gray-50">
                            <x-heroicon-o-arrow-down-tray class="size-4" /> Export CSV
                        </a>
                        <button type="button" @click="$dispatch('open-add-item')"
                                class="inline-flex items-center gap-1 text-sm font-semibold text-white bg-[#D93C3F] rounded-lg px-3 py-1.5 hover:bg-[#bf3033]">
                            <x-heroicon-o-plus class="size-4" /> Add Item
                        </button>
                    </div>
                @endif
            </div>

            @if ($collectionView === 'cards')
                {{-- Filters --}}
                <div class="flex flex-wrap items-center gap-2" role="group" aria-label="Item type">
                    @foreach (\App\Enums\CollectionItemType::filters() as $type => $option)
                        <button type="button" wire:key="item-filter-{{ $type }}" wire:click="setItemFilter('{{ $type }}')"
                                aria-pressed="{{ $itemFilter === $type ? 'true' : 'false' }}"
                                class="px-3 py-1.5 text-sm rounded-full border transition-colors {{ $itemFilter === $type ? 'bg-[#D93C3F] text-white border-[#D93C3F]' : 'border-gray-300 text-gray-700 hover:bg-gray-50' }}">
                            {{ $option['label'] }}
                        </button>
                    @endforeach
                </div>
                <div class="flex flex-wrap items-center gap-2">
                    @foreach (['all' => 'Any status', 'unsigned' => 'Unsigned', 'sent' => 'In the Mail', 'signed' => 'Autographed', 'for_sale' => 'For Sale/Trade'] as $filter => $label)
                        <button type="button" wire:key="card-filter-{{ $filter }}" wire:click="$set('cardFilter', '{{ $filter }}')"
                                class="px-3 py-1 text-xs rounded-full border transition-colors {{ $cardFilter === $filter ? 'bg-gray-900 text-white border-gray-900' : 'border-gray-300 text-gray-600 hover:bg-gray-50' }}">
                            {{ $label }}
                        </button>
                    @endforeach
                    @if ($this->storageLocations->isNotEmpty())
                        <select wire:model.live="storageFilter" aria-label="Storage location"
                                class="ml-auto text-xs border-gray-300 rounded-lg py-1 pl-2 pr-8">
                            <option value="">All locations</option>
                            @foreach ($this->storageLocations as $location)
                                <option value="{{ $location }}">{{ $location }}</option>
                            @endforeach
                        </select>
                    @endif
                </div>

                @if ($this->collectionCards->isEmpty())
                    <div class="text-center py-12">
                        <x-heroicon-o-rectangle-stack class="size-10 mx-auto mb-3 text-gray-300" />
                        <p class="text-gray-500 text-sm">{{ $this->isOwner ? 'Nothing here yet. Scan cards with the Knuckleball app, or add an item above.' : 'No cards to show.' }}</p>
                    </div>
                @else
                    <div class="bg-white border border-gray-200 rounded-lg overflow-hidden divide-y divide-gray-100">
                        @foreach ($this->collectionCards as $card)
                            <div wire:key="collection-card-{{ $card->id }}" class="flex items-center gap-3 p-3">
                                <div class="size-12 shrink-0 rounded-md overflow-hidden bg-gray-100 flex items-center justify-center">
                                    @if ($card->frontImageUrl())
                                        <img src="{{ $card->frontImageUrl() }}" alt="{{ $card->displayName() }}" class="w-full h-full object-cover" />
                                    @else
                                        <x-heroicon-o-photo class="size-5 text-gray-300" />
                                    @endif
                                </div>
                                <div class="flex-1 min-w-0">
                                    <p class="text-sm font-medium truncate">
                                        @if ($card->player)
                                            <a href="{{ $card->player->path() }}" class="hover:underline">{{ $card->displayName() }}</a>
                                        @else
                                            {{ $card->displayName() }}
                                        @endif
                                    </p>
                                    <p class="text-xs text-gray-500 truncate">
                                        {{ $card->isTradingCard() ? ($card->setLabel() ?? 'No set') : $card->item_type->label() }}@if ($card->card_number) #{{ $card->card_number }}@endif
                                        @if ($card->parallel !== 'Base') · {{ $card->parallel }} @endif
                                        @if ($this->isOwner && $card->storage_location) · <x-heroicon-o-archive-box class="size-3 inline -mt-0.5" /> {{ $card->storage_location }} @endif
                                        @if ($card->is_custom_private) · Only you @endif
                                    </p>
                                    @if ($card->story_note)
                                        <p class="text-xs italic text-gray-600 mt-0.5 line-clamp-2">"{{ $card->story_note }}"</p>
                                    @endif
                                </div>
                                <div class="flex items-center gap-2 shrink-0">
                                    @if ($card->is_for_sale_or_trade)
                                        <span class="text-[10px] font-medium rounded-full px-2 py-0.5 bg-gray-50 text-gray-700 border border-gray-200">
                                            {{ $card->asking_price ? '$' . number_format((float) $card->asking_price, 2) : 'For Trade' }}
                                        </span>
                                    @endif
                                    @if ($this->isOwner)
                                        <button type="button" wire:click="advanceCardStatus({{ $card->id }})"
                                                title="Advance status"
                                                class="text-[10px] font-medium rounded-full px-2 py-0.5 {{ $card->ttm_status->badgeClasses() }}">
                                            {{ $card->ttm_status->label() }}
                                        </button>
                                        <button type="button" wire:click="mountAction('editStory', { card: {{ $card->id }} })" title="Edit story"
                                                aria-label="Edit story for {{ $card->displayName() }}" class="text-gray-400 hover:text-gray-600">
                                            <x-heroicon-o-pencil-square class="size-4" />
                                        </button>
                                        <button type="button" wire:click="mountAction('deleteItem', { card: {{ $card->id }} })" title="Remove"
                                                aria-label="Remove {{ $card->displayName() }}" class="text-gray-400 hover:text-red-500">
                                            <x-heroicon-o-trash class="size-4" />
                                        </button>
                                        @unless ($card->is_custom_private)
                                        <button type="button" wire:click="mountAction('listForSale', { card: {{ $card->id }} })"
                                                title="{{ $card->is_for_sale_or_trade ? 'Edit sale/trade listing' : 'List for sale/trade' }}"
                                                class="{{ $card->is_for_sale_or_trade ? 'text-[#D93C3F]' : 'text-gray-400 hover:text-gray-600' }}">
                                            <x-heroicon-o-currency-dollar class="size-4" />
                                        </button>
                                        @endunless
                                    @else
                                        <span class="text-[10px] font-medium rounded-full px-2 py-0.5 {{ $card->ttm_status->badgeClasses() }}">{{ $card->ttm_status->label() }}</span>
                                    @endif
                                </div>
                            </div>
                        @endforeach
                    </div>
                    {{ $this->collectionCards->links() }}
                @endif
            @else
                {{-- My Sets --}}
                <div class="flex items-center gap-4 text-xs text-gray-500">
                    <span class="flex items-center gap-1"><span class="size-2.5 rounded-sm bg-green-500"></span> Signed</span>
                    <span class="flex items-center gap-1"><span class="size-2.5 rounded-sm bg-amber-400"></span> In Transit</span>
                    <span class="flex items-center gap-1"><span class="size-2.5 rounded-sm bg-slate-400"></span> Owned Unsigned</span>
                </div>

                @forelse ($this->trackedSets as $row)
                    @php
                        $set = $row['set'];
                        $progress = $row['progress'];
                        $segments = $progress->segments();
                    @endphp
                    <div wire:key="tracked-set-{{ $set->id }}" class="bg-white border border-gray-200 rounded-xl p-4">
                        <button type="button" wire:click="toggleSet({{ $set->id }})" class="w-full text-left">
                            <div class="flex items-baseline justify-between gap-3">
                                <p class="font-semibold text-sm truncate">{{ $set->displayName() }}</p>
                                <p class="text-xs text-gray-500 shrink-0">{{ $progress->signed }}/{{ $progress->total }} · {{ $progress->completionPercentage() }}%</p>
                            </div>
                            <div class="mt-2 flex h-2.5 w-full overflow-hidden rounded-full bg-gray-100" role="img"
                                 aria-label="{{ $progress->signed }} signed, {{ $progress->inTransit }} in transit, {{ $progress->owned }} owned unsigned of {{ $progress->total }}">
                                <div class="bg-green-500" style="width: {{ $segments['signed'] }}%"></div>
                                <div class="bg-amber-400" style="width: {{ $segments['in_transit'] }}%"></div>
                                <div class="bg-slate-400" style="width: {{ $segments['owned'] }}%"></div>
                            </div>
                        </button>

                        @if ($openSetId === $set->id)
                            @if (count($progress->slots) === 0)
                                <p class="text-xs text-gray-400 mt-3">No checklist yet. Scanned cards will start filling it in.</p>
                            @else
                                <div class="mt-4 grid grid-cols-6 sm:grid-cols-10 md:grid-cols-12 gap-1">
                                    @foreach ($progress->slots as $slot)
                                        <div wire:key="slot-{{ $set->id }}-{{ $slot['checklist_item_id'] }}"
                                             title="#{{ $slot['card_number'] }} {{ $slot['player_name'] }}{{ $slot['parallel'] !== 'Base' ? ' (' . $slot['parallel'] . ')' : '' }}"
                                             @class([
                                                 'aspect-square rounded text-[10px] font-semibold flex items-center justify-center truncate',
                                                 'bg-green-500 text-white' => $slot['status'] === 'signed',
                                                 'bg-amber-400 text-amber-950' => $slot['status'] === 'in_transit',
                                                 'bg-slate-400 text-white' => $slot['status'] === 'owned',
                                                 'bg-gray-100 text-gray-400' => $slot['status'] === 'missing',
                                             ])>
                                            {{ $slot['card_number'] }}
                                        </div>
                                    @endforeach
                                </div>
                            @endif
                        @endif
                    </div>
                @empty
                    <p class="text-gray-400 text-sm text-center py-6">No tracked sets yet.</p>
                @endforelse

                {{-- Personal set trackers --}}
                @if ($this->sets->isNotEmpty())
                    <div>
                        <div class="flex items-center justify-between mb-3">
                            <h2 class="text-sm uppercase tracking-widest text-gray-500 font-medium">Personal Set Trackers</h2>
                            @if ($this->isOwner)
                                <a href="{{ route('sets.index') }}" class="text-sm underline text-gray-500 hover:text-gray-700">Manage</a>
                            @endif
                        </div>
                        <div class="grid grid-cols-3 md:grid-cols-4 lg:grid-cols-5 gap-3">
                            @foreach ($this->sets as $set)
                                @php $pct = $set->completionPercentage(); @endphp
                                <a href="{{ $set->path() }}" wire:key="personal-set-{{ $set->id }}" class="group block">
                                    <div class="aspect-[2/3] rounded-lg overflow-hidden bg-gray-100 group-hover:opacity-90 transition-opacity relative">
                                        @if ($set->cover_image)
                                            <img src="{{ Storage::url($set->cover_image) }}" alt="{{ $set->name }}" class="w-full h-full object-cover" />
                                        @else
                                            <div class="flex flex-col items-center justify-center h-full text-gray-400 p-2 text-center gap-1">
                                                <x-heroicon-o-squares-2x2 class="size-6" />
                                                <span class="text-xs leading-tight">{{ $set->name }}</span>
                                            </div>
                                        @endif
                                        @if ($pct > 0)
                                            <div class="absolute bottom-0 left-0 right-0 h-1 bg-black/20">
                                                <div class="h-full {{ $pct === 100 ? 'bg-amber-400' : 'bg-[#D93C3F]' }}" style="width: {{ $pct }}%"></div>
                                            </div>
                                        @endif
                                    </div>
                                    <p class="text-xs font-medium truncate mt-1.5">{{ $set->name }}</p>
                                    <p class="text-xs text-gray-400">
                                        {{ $set->entries_count }} {{ Str::plural('card', $set->entries_count) }}
                                        @if ($pct > 0) · {{ $pct }}% @endif
                                    </p>
                                </a>
                            @endforeach
                        </div>
                    </div>
                @elseif ($this->isOwner)
                    <div class="text-center">
                        <a href="{{ route('sets.index') }}"
                           class="inline-flex items-center gap-2 bg-gray-900 text-white text-sm font-medium px-4 py-2 rounded-lg hover:bg-gray-700 transition-colors">
                            <x-heroicon-o-plus class="size-4" /> Create a personal set tracker
                        </a>
                    </div>
                @endif
            @endif
        </div>

        {{-- My Packs tab --}}
        <div x-show="tab === 'packs'" x-cloak class="px-4 pt-6 pb-16 space-y-10">
            <div>
                <div class="flex items-center justify-between mb-4">
                    <p class="text-sm uppercase tracking-widest text-gray-500 font-medium">{{ $this->packs->count() }} {{ Str::plural('Pack', $this->packs->count()) }}</p>
                    @if ($this->isOwner)
                        <a href="{{ route('packs.index') }}" class="text-sm underline text-gray-500 hover:text-gray-700">Manage</a>
                    @endif
                </div>
                @if ($this->packs->isNotEmpty())
                    <div class="grid grid-cols-3 md:grid-cols-4 lg:grid-cols-5 gap-3">
                        @foreach ($this->packs as $pack)
                            <div wire:key="pack-{{ $pack->id }}" class="group">
                                <a href="{{ $pack->path() }}" class="block">
                                    <div class="aspect-[2/3] rounded-lg overflow-hidden bg-gray-100 group-hover:opacity-90 transition-opacity">
                                        @if ($pack->cover_image)
                                            <img src="{{ Storage::url($pack->cover_image) }}" alt="{{ $pack->name }}" class="w-full h-full object-cover" />
                                        @else
                                            <div class="flex flex-col items-center justify-center h-full text-gray-400 p-2 text-center gap-1">
                                                <x-heroicon-o-rectangle-stack class="size-6" />
                                                <span class="text-xs leading-tight">{{ $pack->name }}</span>
                                            </div>
                                        @endif
                                    </div>
                                    <p class="text-xs font-medium truncate mt-1.5">{{ $pack->name }}</p>
                                    <p class="text-xs text-gray-400">{{ $pack->players_count }} {{ Str::plural('player', $pack->players_count) }}</p>
                                </a>
                                @if (auth()->check() && ! $this->isOwner)
                                    <button type="button" wire:click="copyPack({{ $pack->id }})"
                                            class="text-xs text-gray-400 underline hover:text-gray-700">
                                        Copy to my profile
                                    </button>
                                @endif
                            </div>
                        @endforeach
                    </div>
                @else
                    <p class="text-gray-400 text-sm text-center py-8">No packs yet.</p>
                @endif
            </div>

            {{-- Watchlist (owner only) --}}
            @if ($this->isOwner)
                <div>
                    <div class="flex items-center justify-between mb-4">
                        <p class="text-sm uppercase tracking-widest text-gray-500 font-medium">
                            Watchlist · {{ $this->watchlist->count() }} {{ Str::plural('Player', $this->watchlist->count()) }}
                        </p>
                        <a href="{{ route('watchlist.index') }}" class="text-sm underline text-gray-500 hover:text-gray-700">Manage</a>
                    </div>

                    @if ($this->watchlist->isEmpty())
                        <div class="text-center py-8">
                            <x-heroicon-o-eye class="size-10 mx-auto mb-3 text-gray-200" />
                            <p class="text-gray-500 text-sm mb-1">No players on your watchlist yet.</p>
                            <p class="text-xs text-gray-400">Add players from their profile page to get signing alerts.</p>
                        </div>
                    @else
                        <div class="space-y-2">
                            @foreach ($this->watchlist as $player)
                                <div wire:key="watch-{{ $player->id }}" class="flex items-center gap-3 bg-white border border-gray-100 rounded-xl p-3">
                                    <div class="size-9 rounded-full overflow-hidden bg-gray-100 shrink-0">
                                        @if ($player->media?->url)
                                            <img src="{{ Storage::url($player->media->url) }}" class="w-full h-full object-cover" />
                                        @else
                                            <x-heroicon-o-user class="size-4 text-gray-300 m-2.5" />
                                        @endif
                                    </div>
                                    <a href="{{ $player->path() }}" class="flex-1 font-medium text-sm text-gray-900 hover:underline">
                                        {{ $player->name }}
                                    </a>
                                    <button wire:click="removeFromWatchlist({{ $player->id }})"
                                            class="text-xs text-gray-400 hover:text-red-500 transition-colors shrink-0">
                                        Remove
                                    </button>
                                </div>
                            @endforeach
                        </div>
                    @endif

                    <div class="mt-6 bg-blue-50 border border-blue-100 rounded-2xl p-4">
                        <div class="flex items-start gap-3">
                            <x-heroicon-o-map-pin class="size-5 text-blue-500 shrink-0 mt-0.5" />
                            <div class="flex-1 min-w-0">
                                <p class="text-sm font-semibold text-blue-800">Get alerts for events near you</p>
                                @if ($this->user->zip_code)
                                    <p class="text-xs text-blue-600 mt-0.5">
                                        Alerts set for within <strong>{{ $this->user->radius ?? 50 }} miles</strong> of
                                        <strong>{{ $this->user->zip_code }}</strong>.
                                        @if ($this->user->card_show_alerts) Card show alerts on. @endif
                                    </p>
                                @else
                                    <p class="text-xs text-blue-600 mt-0.5">Add your zip code in Edit Profile to get notified about signings and shows near you.</p>
                                @endif
                                <button wire:click="mountAction('editProfile')"
                                        class="mt-2 text-xs font-semibold text-blue-700 hover:underline">
                                    {{ $this->user->zip_code ? 'Update location →' : 'Set location →' }}
                                </button>
                            </div>
                        </div>
                    </div>
                </div>
            @endif
        </div>

    </div>

    <x-filament-actions::modals />
</div>
