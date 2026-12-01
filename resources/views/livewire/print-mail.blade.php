<div class="max-w-3xl mx-auto py-10 px-4 space-y-6">
    <div>
        <div class="flex items-center gap-2">
            <h1 class="text-2xl font-bold text-gray-900">Print Envelopes &amp; Labels</h1>
            <span class="text-[10px] font-black uppercase tracking-widest text-white bg-[#D93C3F] rounded-full px-2 py-0.5">Pro</span>
        </div>
        <p class="text-sm text-gray-500 mt-1">Pick the players you're mailing, then print #10 envelopes, SASEs or Avery 5160 address labels.</p>
    </div>

    {{-- Return address --}}
    <form wire:submit="saveReturnAddress" class="bg-white border border-gray-100 rounded-2xl p-6 space-y-3">
        <div class="flex items-center justify-between">
            <h2 class="text-sm font-bold uppercase tracking-widest text-gray-500">Your Return Address</h2>
            @if ($returnAddressSaved)
                <span class="text-xs font-semibold text-green-600">Saved</span>
            @endif
        </div>
        <p class="text-xs text-gray-400">Printed in the corner of each envelope and as the address on your SASEs. Only you can see it.</p>
        <div class="grid grid-cols-1 sm:grid-cols-2 gap-3">
            @foreach ([
                'mailing_name' => 'Name',
                'mailing_address_1' => 'Street address',
                'mailing_address_2' => 'Apt, suite (optional)',
                'mailing_city' => 'City',
                'mailing_state' => 'State',
                'mailing_postal_code' => 'ZIP / postal code',
            ] as $field => $label)
                <div>
                    <label for="{{ $field }}" class="block text-xs font-semibold text-gray-600 mb-1">{{ $label }}</label>
                    <input id="{{ $field }}" type="text" wire:model="{{ $field }}" class="w-full rounded-lg border border-gray-300 px-3 py-2 text-sm" />
                    @error($field) <p class="text-xs text-red-600 mt-1">{{ $message }}</p> @enderror
                </div>
            @endforeach
        </div>
        <button type="submit" class="px-4 py-2 text-sm font-semibold text-white rounded-lg" style="background-color:#D93C3F;">Save return address</button>
    </form>

    {{-- Player picker --}}
    <div class="bg-white border border-gray-100 rounded-2xl p-6 space-y-4">
        <h2 class="text-sm font-bold uppercase tracking-widest text-gray-500">Who Are You Mailing?</h2>

        <div>
            <label for="player-search" class="sr-only">Search players</label>
            <input id="player-search" type="search" wire:model.live.debounce.300ms="search" placeholder="Search players by name"
                   class="w-full rounded-lg border border-gray-300 px-3 py-2 text-sm" />
            @if ($this->searchResults->isNotEmpty())
                <div class="mt-2 border border-gray-100 rounded-lg divide-y divide-gray-100">
                    @foreach ($this->searchResults as $player)
                        <button type="button" wire:key="search-{{ $player->id }}" wire:click="toggle({{ $player->id }})"
                                class="w-full flex items-center justify-between px-3 py-2 text-sm hover:bg-gray-50 text-left">
                            <span>{{ $player->name }}</span>
                            <span class="text-xs font-semibold {{ in_array($player->id, $selected, true) ? 'text-green-600' : 'text-[#CB504B]' }}">
                                {{ in_array($player->id, $selected, true) ? 'Added' : 'Add' }}
                            </span>
                        </button>
                    @endforeach
                </div>
            @endif
        </div>

        @if ($this->suggestions->isNotEmpty())
            <div>
                <div class="flex items-center justify-between mb-2">
                    <p class="text-xs font-semibold text-gray-500">From your unsigned cards and watchlist</p>
                    <button type="button" wire:click="selectAllSuggestions" class="text-xs font-semibold text-[#CB504B] hover:underline">Select all</button>
                </div>
                <div class="flex flex-wrap gap-2">
                    @foreach ($this->suggestions as $player)
                        <button type="button" wire:key="suggestion-{{ $player->id }}" wire:click="toggle({{ $player->id }})"
                                class="px-3 py-1 text-xs rounded-full border transition-colors {{ in_array($player->id, $selected, true) ? 'bg-gray-900 text-white border-gray-900' : 'border-gray-300 text-gray-600 hover:bg-gray-50' }}">
                            {{ $player->name }}
                        </button>
                    @endforeach
                </div>
            </div>
        @endif

        <div class="border-t border-gray-100 pt-4">
            <div class="flex items-center justify-between mb-2">
                <p class="text-sm font-semibold text-gray-900">{{ $this->selectedAddresses->count() }} ready to print</p>
                @if ($selected)
                    <button type="button" wire:click="clearSelection" class="text-xs text-gray-400 hover:text-gray-600">Clear</button>
                @endif
            </div>
            @if ($this->missingAddressCount > 0)
                <p class="text-xs text-amber-700 mb-2">{{ $this->missingAddressCount }} selected {{ Str::plural('player', $this->missingAddressCount) }} {{ $this->missingAddressCount === 1 ? "doesn't" : "don't" }} have a verified address yet and will be skipped.</p>
            @endif
            <div class="grid grid-cols-1 sm:grid-cols-2 gap-2">
                @foreach ($this->selectedAddresses as $entry)
                    <div wire:key="selected-{{ $entry['player']->id }}" class="text-xs text-gray-600 border border-gray-100 rounded-lg p-2 leading-snug">
                        @foreach ($entry['lines'] as $line)<div class="{{ $loop->first ? 'font-semibold text-gray-900' : '' }}">{{ $line }}</div>@endforeach
                    </div>
                @endforeach
            </div>
        </div>
    </div>

    {{-- Print options --}}
    <div class="grid grid-cols-2 sm:grid-cols-4 gap-3">
        @php $hasRecipients = $this->selectedAddresses->isNotEmpty(); $hasReturn = auth()->user()->hasReturnAddress(); @endphp
        @foreach ([
            ['envelopes', '#10 Envelopes', 'Player address + your return address', $hasRecipients && $hasReturn],
            ['sase', 'SASEs', 'Addressed back to you, one per player', $hasRecipients && $hasReturn],
            ['labels', 'Address Labels', 'Avery 5160 / 8160 sheets', $hasRecipients],
            ['return-labels', 'Return Labels', 'A full sheet of your address', $hasReturn],
        ] as [$format, $title, $hint, $enabled])
            @if ($enabled)
                <a href="{{ $this->printUrl($format) }}" target="_blank" rel="noopener"
                   class="block bg-white border-2 border-gray-200 hover:border-[#D93C3F] rounded-xl p-4 transition-colors">
                    <p class="text-sm font-bold text-gray-900">{{ $title }}</p>
                    <p class="text-xs text-gray-500 mt-1">{{ $hint }}</p>
                </a>
            @else
                <div class="bg-gray-50 border-2 border-gray-100 rounded-xl p-4 opacity-60" aria-disabled="true">
                    <p class="text-sm font-bold text-gray-500">{{ $title }}</p>
                    <p class="text-xs text-gray-400 mt-1">{{ in_array($format, ['envelopes', 'sase', 'return-labels'], true) && ! $hasReturn ? 'Save your return address first' : 'Choose players first' }}</p>
                </div>
            @endif
        @endforeach
    </div>
</div>
