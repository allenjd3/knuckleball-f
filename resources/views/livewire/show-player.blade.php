<div class="max-w-7xl mx-auto py-12">
    <div class="flex flex-col md:flex-row gap-8 justify-center max-w-3xl mx-auto">
        <div class="mx-auto flex flex-col items-center gap-3 min-w-36">
            @auth
                @if ($this->player->media?->url)
                    <img src="{{ Storage::url($this->player->media?->url) }}" alt="{{ $player->name }}" class="size-44 rounded-full" />
                @else
                    <div class="flex size-44 border-4 border-dashed border-gray-200 rounded-full text-center text-gray-500 justify-center items-center">
                        <p class="">No photo</p>
                    </div>
                @endif
            @else
                <div class="flex size-44 border-4 border-dashed border-gray-200 rounded-full text-center text-gray-500 justify-center items-center p-4">
                    <p class="text-sm"><a href="{{ route('login') }}" class="font-semibold hover:underline">Login</a> to view photo</p>
                </div>
            @endauth

            @auth
                @php
                    $showEdit = auth()->user()->isSuperAdmin() && auth()->user()->can('update', $player);
                    $showAdmin = auth()->user()->can('update', $player);
                    $showWantList = auth()->user()->isPublished();
                    $hasAny = $showEdit || $showAdmin || $showWantList;
                @endphp
                @if ($hasAny)
                    <div class="w-full bg-white border border-gray-200 rounded-lg overflow-hidden divide-y divide-gray-100">
                        @if ($showEdit)
                            <a href="{{ route('filament.cp.resources.players.edit', $player) }}" class="flex items-center gap-3 px-4 py-3 text-sm font-medium hover:bg-gray-50 w-full">
                                <x-heroicon-o-pencil-square class="size-4 text-gray-500 shrink-0" />
                                Edit player
                            </a>
                        @endif
                        @if ($showAdmin)
                            <button wire:click="mountAction('createFee')" class="flex items-center gap-3 px-4 py-3 text-sm font-medium hover:bg-gray-50 w-full text-left">
                                <x-heroicon-o-currency-dollar class="size-4 text-gray-500 shrink-0" />
                                New fee
                            </button>
                            <button wire:click="mountAction('associateTag')" class="flex items-center gap-3 px-4 py-3 text-sm font-medium hover:bg-gray-50 w-full text-left">
                                <x-heroicon-o-tag class="size-4 text-gray-500 shrink-0" />
                                Associate tag
                            </button>
                        @endif
                        @if ($showWantList)
                            <button wire:click="mountAction('addToPack')" class="flex items-center gap-3 px-4 py-3 text-sm font-medium hover:bg-gray-50 w-full text-left">
                                <x-heroicon-o-bookmark class="size-4 text-gray-500 shrink-0" />
                                Add to Pack
                            </button>
                        @endif
                        <button wire:click="toggleWatchlist"
                                class="flex items-center gap-3 px-4 py-3 text-sm font-medium hover:bg-gray-50 w-full text-left">
                            <x-heroicon-o-eye class="size-4 text-gray-500 shrink-0" />
                            {{ $this->isWatching ? 'Remove from Watchlist' : 'Add to Watchlist' }}
                        </button>
                    </div>
                @endif
            @endauth
        </div>
        <div class="flex-1">
            <div class="flex gap-2 items-center">
                <h1 class="text-3xl">{{ $player->name }}</h1>
            </div>
            <div class="border-b border-black"></div>
            <div class="mb-4 text-lg">
                @if ($player->response_rate)
                    TTM Response Rate: {{ $player->response_rate }}
                @endif
                @if ($player->in_person_response_rate)
                    @if ($player->response_rate)
                        |
                    @endif
                    In Person Response Rate: {{ $player->in_person_response_rate }}
                @endif
                @if ($player->fees_required)
                    @if ($player->response_rate || $player->in_person_response_rate)
                        |
                    @endif
                    Fees Required
                @endif
            </div>
            <div class="mb-4 p-2">
                <p class="text-xs font-bold uppercase tracking-widest text-gray-400 mb-1">Address</p>
                @if ($this->address?->exists || $this->address?->exists && $this->hasUnpublishedAddress)
                    @if ($this->player->is_not_deceased)
                        @can('viewAny', App\Models\Address::class)
                            <p>{{ $this->address->address_1 }}</p>
                            <p>{{ $this->address->address_2 }}</p>
                            <p>{{ $this->address->city }}, {{ $this->address->state }}</p>
                            <p>{{ $this->address->postal_code }}</p>
                        @else
                            <div class="border-4 border-dashed border-gray-200 mb-2 rounded-xl h-8 w-full">&nbsp;</div>
                            <div class="border-4 border-dashed border-gray-200 rounded-xl h-8 w-full">&nbsp;</div>
                            <p>Only authorized users can view addresses.
                            @guest
                                <a href="{{ route('login') }}" class="font-bold hover:underline">Login</a>
                            @endguest
                            </p>
                        @endcan
                    @else
                        <div class="border-4 border-dashed border-gray-200 mb-2 rounded-xl h-8 w-full">&nbsp;</div>
                        <div class="border-4 border-dashed border-gray-200 rounded-xl h-8 w-full">&nbsp;</div>
                        <p>This player's address has been archived</p>
                    @endif
                    @if ($this->hasUnpublishedAddress)
                        <p class="font-bold text-green-500">Thanks for your submission. It is in review!</p>
                    @endif
                @elseif ($this->hasUnpublishedAddress)
                    <p class="p-8 border-4 rounded-lg border-green-200 border-dashed text-green-500 font-bold">Thanks for your submission. It is in review!</p>
                @else
                    <div class="text-center p-8 border-4 rounded-lg border-gray-200 border-dashed text-gray-500">
                        <p>This player doesn't have an address yet.</p>
                        <p>Help us find this one! Know where to reach them?</p>
                        @guest
                            <x-filament::button
                                tag="a"
                                class="mt-4"
                                :href="route('login')"
                            >
                                Add the address!
                            </x-filament::button>
                        @else
                            @can('update', $player)
                                <div class="mt-4">{{ $this->createAddress }}</div>
                            @endcan
                        @endguest
                    </div>
                @endif

                @if ($this->player->is_not_deceased && $this->player->published_at?->isPast())
                    <div class="mt-3 flex flex-wrap items-center gap-3">
                        @can('create', App\Models\InformationRequest::class)
                            <x-filament::button
                                size="sm"
                                :color="$this->hasRequestedAddress ? 'gray' : 'primary'"
                                outlined
                                wire:click="toggleAddressRequest"
                            >
                                @if ($this->hasRequestedAddress)
                                    Requested · Withdraw
                                @elseif ($this->addressRequest)
                                    I want this too
                                @else
                                    {{ $this->address?->exists ? 'Request an updated address' : 'Request this address' }}
                                @endif
                            </x-filament::button>
                        @endcan
                        @if ($this->addressRequest)
                            <span class="text-sm text-gray-500">
                                {{ $this->addressRequest->supporters_count }} {{ Str::plural('member', $this->addressRequest->supporters_count) }} {{ $this->addressRequest->supporters_count === 1 ? 'wants' : 'want' }} {{ $this->address?->exists ? 'an updated address' : 'this address' }}
                            </span>
                        @endif
                    </div>
                @endif

                @if (isset($unpublishedAddress))
                    <p class="font-bold text-green-500">There is an unpublished address for your review. <a href="{{ route('filament.cp.resources.addresses.edit', ['record' => data_get($unpublishedAddress, 'id')]) }}" class="text-black hover:underline">Review It</a></p>
                @endif

                @if ($this->address?->exists)
                    @can('update', $player)
                        <div class="mt-2">{{ $this->createAddress }}</div>
                    @endcan
                @endif
                <x-filament-actions::modals />
            </div>
            <div>
                @if (auth()->check() && $this->tags->count())
                    <p class="text-xs font-bold uppercase tracking-widest text-gray-400 px-2 mb-1">Tags</p>
                    <div class="flex flex-wrap">
                        @foreach ($this->tags as $tag)
                            <x-filament::button
                                class="tag {{ $tag->slug }} {{ is_null($tag->pivot->approved_at) ? 'opacity-50' : '' }}"
                                :x-tooltip.raw="is_null($tag->pivot->approved_at) ? 'Pending Approval' : $tag->description"
                            >
                                {{ $tag->label }}
                            </x-filament::button>
                        @endforeach
                    </div>
                @endif
            </div>
            <div>
                <p class="text-xs font-bold uppercase tracking-widest text-gray-400 px-2 mb-1">Fees</p>
                <div class="flex divide-x divide-black">
                    @forelse ($this->fees as $fee)
                        <div class="px-2">
                            ${{ $fee->amount }} per {{ str($fee->feeMaterial->name) }}
                            @can('update', $this->player)
                                <livewire:edit-fee wire:key="edit-fee-{{ $fee->id }}" :$fee />
                            @endcan
                        </div>
                    @empty
                        <p class="px-2">No fees yet!</p>
                    @endforelse
                </div>
            </div>
            @if ($this->player->note)
                <div>
                    <p class="text-xs font-bold uppercase tracking-widest text-gray-400 px-2 mt-8 mb-1">Note</p>
                    <div>{!! nl2br($this->player->note) !!}</div>
                </div>
            @endif
        </div>
    </div>
    @if ($this->myCards->isNotEmpty())
        <section class="mt-8 max-w-3xl mx-auto" aria-labelledby="in-your-collection">
            <div class="flex items-center justify-between mb-3">
                <h2 id="in-your-collection" class="text-xs font-bold uppercase tracking-widest text-gray-400">
                    In Your Collection <span class="text-gray-300">({{ $this->myCards->count() }} {{ Str::plural('card', $this->myCards->count()) }})</span>
                </h2>
                <a href="{{ route('users.profile', ['user' => auth()->user(), 'tab' => 'collection']) }}" class="text-xs font-semibold text-[#CB504B] hover:underline">
                    View collection →
                </a>
            </div>
            <div class="bg-white border border-gray-200 rounded-lg divide-y divide-gray-100 overflow-hidden">
                @foreach ($this->myCards as $myCard)
                    <div wire:key="my-card-{{ $myCard->id }}" class="flex items-center gap-3 p-3">
                        <div class="size-12 shrink-0 rounded-md overflow-hidden bg-gray-100 flex items-center justify-center">
                            @if ($myCard->frontImageUrl())
                                <img src="{{ $myCard->frontImageUrl() }}" alt="{{ $myCard->displayName() }} card" class="w-full h-full object-cover" />
                            @else
                                <x-heroicon-o-photo class="size-5 text-gray-300" />
                            @endif
                        </div>
                        <div class="flex-1 min-w-0">
                            <p class="text-sm font-medium truncate">
                                {{ $myCard->setLabel() ?? 'Card' }}@if ($myCard->card_number) #{{ $myCard->card_number }}@endif
                                @if ($myCard->parallel !== 'Base')<span class="text-gray-500"> · {{ $myCard->parallel }}</span>@endif
                            </p>
                            <p class="text-xs text-gray-500 truncate">
                                @if ($myCard->storage_location)<x-heroicon-o-archive-box class="size-3 inline -mt-0.5" /> {{ $myCard->storage_location }}@endif
                                @if ($myCard->is_for_sale_or_trade) · Listed for sale/trade @endif
                            </p>
                        </div>
                        <span class="shrink-0 text-[10px] font-semibold rounded-full px-2 py-0.5 {{ $myCard->ttm_status->badgeClasses() }}">{{ $myCard->ttm_status->label() }}</span>
                    </div>
                @endforeach
            </div>
        </section>
    @endif
    @if ($this->cardsAvailableFromMembers->isNotEmpty())
        <section class="mt-8 max-w-3xl mx-auto" aria-labelledby="available-from-members">
            <div class="flex items-center justify-between mb-3">
                <h2 id="available-from-members" class="text-xs font-bold uppercase tracking-widest text-gray-400">
                    Available from Members <span class="text-gray-300">(For Sale / Trade)</span>
                </h2>
                <span class="text-[10px] font-black uppercase tracking-widest text-white bg-[#D93C3F] rounded-full px-2 py-0.5">Pro</span>
            </div>
            <div class="bg-white border border-gray-200 rounded-lg divide-y divide-gray-100 overflow-hidden">
                @foreach ($this->cardsAvailableFromMembers as $listing)
                    <div wire:key="member-listing-{{ $listing->id }}" class="flex items-center gap-3 p-3">
                        <div class="size-12 shrink-0 rounded-md overflow-hidden bg-gray-100 flex items-center justify-center">
                            @if ($listing->frontImageUrl())
                                <img src="{{ $listing->frontImageUrl() }}" alt="{{ $listing->displayName() }} card" class="w-full h-full object-cover" />
                            @else
                                <x-heroicon-o-photo class="size-5 text-gray-300" />
                            @endif
                        </div>
                        <div class="flex-1 min-w-0">
                            <p class="text-sm font-medium truncate">
                                {{ $listing->setLabel() ?? 'Card' }}@if ($listing->card_number) #{{ $listing->card_number }}@endif
                                @if ($listing->parallel !== 'Base')<span class="text-gray-500"> · {{ $listing->parallel }}</span>@endif
                            </p>
                            <p class="text-xs text-gray-500 truncate">
                                <span class="inline-block rounded-full px-1.5 py-0.5 text-[10px] font-semibold {{ $listing->ttm_status->badgeClasses() }}">{{ $listing->ttm_status->label() }}</span>
                                @if ($listing->trade_sale_note) · {{ $listing->trade_sale_note }} @endif
                            </p>
                            @if ($provenance = $listing->provenanceReturn())
                                <a href="{{ route('returns.show', $provenance) }}" class="inline-flex items-center gap-1 text-[11px] font-semibold text-green-700 hover:underline">
                                    <x-heroicon-s-check-badge class="size-3.5" /> TTM return logged {{ $provenance->returned_date->format('M j, Y') }}
                                </a>
                            @endif
                        </div>
                        <div class="text-right shrink-0">
                            <p class="text-sm font-bold">{{ $listing->asking_price ? '$' . number_format((float) $listing->asking_price, 2) : 'Trade' }}</p>
                            @auth
                                <button type="button" wire:click="messageSeller({{ $listing->id }})" class="text-xs font-semibold text-[#CB504B] hover:underline">
                                    Message {{ '@' . $listing->user->handle }} →
                                </button>
                                <p class="text-[11px] text-gray-400">{{ $listing->user->marketplaceReputation()->label() }}</p>
                            @else
                                <a href="{{ route('login') }}" class="text-xs font-semibold text-[#CB504B] hover:underline">
                                    Log in to message {{ '@' . $listing->user->handle }} →
                                </a>
                            @endauth
                        </div>
                    </div>
                @endforeach
            </div>
        </section>
    @endif
    <div class="mt-4">
        <livewire:compare-autographs :player="$player" wire:key="compare-autographs-{{ $player->id }}" />
    </div>
    <div class="mt-4" x-data="{ autographTab: 'ttm' }">
        <x-filament::tabs label="Autograph Type" class="mb-4">
            <x-filament::tabs.item
                x-on:click="autographTab = 'ttm'"
                :alpine-active="'autographTab === \'ttm\''"
            >
                TTM
            </x-filament::tabs.item>
            <x-filament::tabs.item
                x-on:click="autographTab = 'in_person'"
                :alpine-active="'autographTab === \'in_person\''"
            >
                In Person
            </x-filament::tabs.item>
        </x-filament::tabs>

        <div x-show="autographTab === 'ttm'" class="overflow-x-auto">
            {{ $this->table }}
        </div>
        <div x-show="autographTab === 'in_person'" x-cloak class="overflow-x-auto">
            <livewire:in-person-autographs-table :player="$player" wire:key="in-person-autographs-{{ $player->id }}" />
        </div>
    </div>
</div>
