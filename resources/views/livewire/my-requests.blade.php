<div class="max-w-2xl mx-auto py-12 px-4">
    <div class="flex items-start justify-between gap-4 mb-8">
        <div>
            <h1 class="text-2xl font-bold text-gray-900 mb-1">My Requests</h1>
            <p class="text-sm text-gray-500">Addresses and players you've asked for. We'll notify you when one is added.</p>
        </div>
        @can('create', App\Models\InformationRequest::class)
            <div class="shrink-0">{{ $this->requestPlayerAction }}</div>
        @endcan
    </div>

    <div class="space-y-3">
        @forelse ($this->requests as $request)
            <div wire:key="request-{{ $request->id }}" class="bg-white border border-gray-100 rounded-2xl p-4 flex items-center gap-4">
                <div class="flex-1 min-w-0">
                    @if ($request->player)
                        <a href="{{ $request->player->path() }}" class="font-semibold text-gray-900 hover:underline text-sm">{{ $request->displayName() }}</a>
                    @else
                        <p class="font-semibold text-gray-900 text-sm">{{ $request->displayName() }}</p>
                    @endif
                    <p class="text-xs text-gray-500 mt-0.5">
                        {{ $request->type->label() }}@if ($request->category) · {{ $request->category->name }}@endif
                        · {{ $request->supporters_count }} {{ Str::plural('member', $request->supporters_count) }}
                    </p>
                    @if ($request->decline_reason)
                        <p class="text-xs text-gray-500 mt-1">{{ $request->decline_reason }}</p>
                    @endif
                </div>
                <span class="text-xs font-medium rounded-full px-2 py-0.5 {{ $request->status->badgeClasses() }}">{{ $request->status->label() }}</span>
                @if ($request->isOpen())
                    <button type="button" wire:click="withdraw({{ $request->id }})" class="shrink-0 text-xs font-medium text-gray-400 hover:text-red-500 transition-colors">Withdraw</button>
                @endif
            </div>
        @empty
            <div class="text-center py-16 text-gray-400">
                <x-heroicon-o-hand-raised class="size-10 mx-auto mb-3 text-gray-200" />
                <p class="text-sm">You haven't requested anything yet.</p>
                <p class="text-xs mt-1">Ask for an address from a player's page, or request a missing player.</p>
            </div>
        @endforelse
    </div>
    <x-filament-actions::modals />
</div>
