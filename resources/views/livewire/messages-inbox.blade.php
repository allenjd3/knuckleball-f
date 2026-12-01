<div class="max-w-2xl mx-auto py-12 px-4">
    <div class="flex items-center justify-between gap-4 mb-1">
        <h1 class="text-2xl font-bold text-gray-900">Messages</h1>
        <button type="button" wire:click="toggleComposer" aria-expanded="{{ $composing ? 'true' : 'false' }}"
                class="inline-flex items-center gap-1.5 px-3 py-2 text-sm font-semibold rounded-lg {{ $composing ? 'border border-gray-300 text-gray-700 hover:bg-gray-50' : 'text-white bg-[#D93C3F] hover:bg-[#bf3033]' }}">
            @if ($composing)
                Cancel
            @else
                <x-heroicon-o-pencil-square class="size-4" /> New message
            @endif
        </button>
    </div>
    <p class="text-sm text-gray-500 mb-8">Talk with any member about returns, cards and trades. Knuckleball never holds cards or payments; you ship to each other directly.</p>

    @if ($error)
        <p role="alert" class="mb-4 rounded-lg bg-red-50 px-4 py-3 text-sm text-red-700">{{ $error }}</p>
    @endif

    @if ($composing)
        <div class="mb-6">
            <label for="member-search" class="block text-sm font-semibold text-gray-700 mb-1">To</label>
            <input id="member-search" type="search" wire:model.live.debounce.300ms="search" maxlength="60" autofocus autocomplete="off"
                   placeholder="Search members by name or handle" class="w-full rounded-lg border border-gray-300 px-3 py-2.5" />

            @if ($this->members->isNotEmpty())
                <ul class="mt-2 bg-white border border-gray-200 rounded-2xl divide-y divide-gray-100 overflow-hidden">
                    @foreach ($this->members as $member)
                        <li wire:key="member-{{ $member->id }}">
                            <button type="button" wire:click="startConversation({{ $member->id }})" class="w-full flex items-center gap-3 p-3 text-left hover:bg-gray-50">
                                <img src="{{ $member->profile_photo_url }}" alt="" class="size-9 rounded-full object-cover bg-gray-100 shrink-0" />
                                <span class="min-w-0">
                                    <span class="block text-sm font-semibold text-gray-900 truncate">{{ $member->name }}</span>
                                    <span class="block text-xs text-gray-500 truncate">{{ '@' . $member->handle }}</span>
                                </span>
                            </button>
                        </li>
                    @endforeach
                </ul>
            @elseif (mb_strlen(trim($search)) >= 2)
                <p class="mt-2 text-sm text-gray-500">No members match that name.</p>
            @endif
        </div>
    @endif

    <div class="bg-white border border-gray-200 rounded-2xl divide-y divide-gray-100 overflow-hidden">
        @forelse ($this->conversations as $row)
            @php
                $conversation = $row['conversation'];
                $other = $row['other'];
                $latest = $conversation->latestMessage;
            @endphp
            <a href="{{ $conversation->path() }}" wire:key="conversation-{{ $conversation->id }}"
               class="flex items-center gap-3 p-4 hover:bg-gray-50 transition-colors">
                <img src="{{ $other?->profile_photo_url }}" alt="" class="size-10 rounded-full object-cover bg-gray-100 shrink-0" />
                <div class="flex-1 min-w-0">
                    <div class="flex items-baseline justify-between gap-3">
                        <p class="text-sm {{ $row['unread'] ? 'font-bold text-gray-900' : 'font-medium text-gray-800' }} truncate">{{ $other?->name ?? 'Member' }}</p>
                        <p class="text-xs text-gray-400 shrink-0">{{ $conversation->last_message_at?->diffForHumans(short: true) }}</p>
                    </div>
                    @if ($conversation->userCard)
                        <p class="text-xs text-[#CB504B] truncate">
                            {{ $conversation->userCard->displayName() }} · {{ $conversation->userCard->setLabel() ?? 'Card' }}@if ($conversation->userCard->card_number) #{{ $conversation->userCard->card_number }}@endif
                        </p>
                    @endif
                    <p class="text-sm {{ $row['unread'] ? 'text-gray-900' : 'text-gray-500' }} truncate">
                        @if ($latest)
                            {{ $latest->user_id === auth()->id() ? 'You: ' : '' }}{{ $latest->body }}
                        @else
                            No messages yet
                        @endif
                    </p>
                </div>
                @if ($row['unread'])
                    <span class="shrink-0 min-w-5 h-5 px-1.5 rounded-full bg-[#D93C3F] text-white text-xs font-bold flex items-center justify-center">{{ $row['unread'] }}</span>
                @endif
            </a>
        @empty
            <div class="text-center py-12 px-6">
                <x-heroicon-o-chat-bubble-left-right class="size-10 mx-auto mb-3 text-gray-300" />
                <p class="text-sm text-gray-500">No conversations yet.</p>
                <p class="text-xs text-gray-400 mt-1">Tap New message to find a member, or message a card's owner from any player page.</p>
            </div>
        @endforelse
    </div>

    <div class="mt-8">
        <button type="button" wire:click="$toggle('settingsOpen')" aria-expanded="{{ $settingsOpen ? 'true' : 'false' }}" class="text-sm font-semibold text-gray-600 underline hover:text-gray-900">Message settings</button>

        @if ($settingsOpen)
            <div class="mt-4 bg-white border border-gray-200 rounded-2xl p-5 space-y-6">
                <div>
                    <label for="message-privacy" class="block text-sm font-semibold text-gray-700 mb-1">Who can message me</label>
                    <select id="message-privacy" wire:model.live="messagePrivacy" class="w-full sm:w-72 rounded-lg border border-gray-300 px-3 py-2 text-sm">
                        @foreach (\App\Enums\MessagePrivacy::options() as $value => $label)
                            <option value="{{ $value }}">{{ $label }}</option>
                        @endforeach
                    </select>
                    <p class="mt-2 text-xs text-gray-500">Members can still reply to you and ask about cards you list for sale or trade.</p>
                </div>

                <div>
                    <p class="text-sm font-semibold text-gray-700">Blocked members</p>
                    <ul class="mt-2 divide-y divide-gray-100">
                        @forelse ($this->blockedMembers as $member)
                            <li wire:key="blocked-{{ $member->id }}" class="flex items-center justify-between gap-3 py-2">
                                <span class="min-w-0 truncate text-sm text-gray-900">{{ $member->name }} <span class="text-gray-500">{{ '@' . $member->handle }}</span></span>
                                <button type="button" wire:click="unblock({{ $member->id }})" class="text-sm font-semibold text-[#B23F3A] hover:underline">Unblock</button>
                            </li>
                        @empty
                            <li class="py-2 text-sm text-gray-500">You haven't blocked anyone.</li>
                        @endforelse
                    </ul>
                </div>
            </div>
        @endif
    </div>
</div>
