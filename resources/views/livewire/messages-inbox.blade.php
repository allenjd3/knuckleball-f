<div class="max-w-2xl mx-auto py-12 px-4">
    <h1 class="text-2xl font-bold text-gray-900 mb-1">Messages</h1>
    <p class="text-sm text-gray-500 mb-8">Deals, offers and trades with other members. Knuckleball never holds cards or payments; you ship to each other directly.</p>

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
                <p class="text-xs text-gray-400 mt-1">Find a card under "Available from Members" on any player page and message the owner.</p>
            </div>
        @endforelse
    </div>
</div>
