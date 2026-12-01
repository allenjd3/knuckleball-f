<div class="max-w-2xl mx-auto py-8 px-4" wire:poll.15s>
    <a href="{{ route('messages.index') }}" class="text-sm text-gray-500 hover:text-gray-700">← Messages</a>

    <div class="flex items-center gap-3 mt-4 mb-4">
        <img src="{{ $this->other?->profile_photo_url }}" alt="" class="size-11 rounded-full object-cover bg-gray-100" />
        <div class="min-w-0">
            <h1 class="text-xl font-bold text-gray-900 truncate">{{ $this->other?->name ?? 'Member' }}</h1>
            @if ($this->other)
                <p class="text-xs text-gray-500">
                    <a href="{{ $this->other->path() }}" class="hover:underline">{{ '@' . $this->other->handle }}</a>
                    · {{ $this->otherReputation->label() }}
                </p>
            @endif
        </div>
    </div>

    @if ($this->other)
        <div class="flex items-center gap-4 mb-4 text-sm">
            <button type="button" wire:click="$toggle('reportOpen')" aria-expanded="{{ $reportOpen ? 'true' : 'false' }}" class="text-gray-600 underline hover:text-gray-900">Report</button>
            <button type="button" wire:click="toggleBlock" class="text-gray-600 underline hover:text-gray-900">{{ $this->hasBlockedOther ? 'Unblock' : 'Block' }}</button>
        </div>
    @endif

    @if ($notice)
        <p role="status" class="mb-4 rounded-lg bg-green-50 px-4 py-3 text-sm text-green-800">{{ $notice }}</p>
    @endif

    @if ($reportOpen)
        <form wire:submit="report" class="bg-white border border-gray-200 rounded-xl p-4 mb-4 space-y-3">
            <p class="text-sm text-gray-700">Our team will see the recent messages in this conversation. {{ $this->other?->name }} won't be told who reported it.</p>
            <div>
                <label for="report-reason" class="block text-xs font-semibold text-gray-600 mb-1">Reason</label>
                <select id="report-reason" wire:model="reportReason" class="w-full rounded-lg border border-gray-300 px-3 py-2 text-sm">
                    <option value="">Choose a reason</option>
                    @foreach (\App\Enums\MessageReportReason::options() as $value => $label)
                        <option value="{{ $value }}">{{ $label }}</option>
                    @endforeach
                </select>
                @error('reportReason') <p class="text-xs text-red-600 mt-1">{{ $message }}</p> @enderror
            </div>
            <div>
                <label for="report-details" class="block text-xs font-semibold text-gray-600 mb-1">Anything else (optional)</label>
                <textarea id="report-details" wire:model="reportDetails" rows="2" maxlength="1000" class="w-full rounded-lg border border-gray-300 px-3 py-2 text-sm"></textarea>
            </div>
            <label class="flex items-center gap-2 text-sm text-gray-700"><input type="checkbox" wire:model="reportBlock" class="rounded border-gray-300" /> Also block {{ $this->other?->name }}</label>
            <button type="submit" class="px-4 py-2 text-sm font-semibold text-white rounded-lg bg-[#D93C3F] hover:bg-[#bf3033]">Send report</button>
        </form>
    @endif

    {{-- The card being discussed --}}
    @if ($this->card)
        <div class="bg-white border border-gray-200 rounded-xl p-3 flex items-center gap-3 mb-4">
            <div class="size-12 shrink-0 rounded-md overflow-hidden bg-gray-100 flex items-center justify-center">
                @if ($this->card->frontImageUrl())
                    <img src="{{ $this->card->frontImageUrl() }}" alt="" class="w-full h-full object-cover" />
                @else
                    <x-heroicon-o-photo class="size-5 text-gray-300" />
                @endif
            </div>
            <div class="flex-1 min-w-0">
                <p class="text-sm font-semibold truncate">{{ $this->card->displayName() }}</p>
                <p class="text-xs text-gray-500 truncate">
                    {{ $this->card->setLabel() ?? 'Card' }}@if ($this->card->card_number) #{{ $this->card->card_number }}@endif
                    · <span class="inline-block rounded-full px-1.5 py-0.5 text-[10px] font-semibold {{ $this->card->ttm_status->badgeClasses() }}">{{ $this->card->ttm_status->label() }}</span>
                </p>
                @if ($this->provenance)
                    <a href="{{ route('returns.show', $this->provenance) }}" class="inline-flex items-center gap-1 text-[11px] font-semibold text-green-700 hover:underline mt-0.5">
                        <x-heroicon-s-check-badge class="size-3.5" /> TTM return logged {{ $this->provenance->returned_date->format('M j, Y') }}
                    </a>
                @endif
            </div>
            <div class="text-right shrink-0">
                @if ($this->card->is_for_sale_or_trade)
                    <p class="text-sm font-bold">{{ $this->card->asking_price ? '$' . number_format((float) $this->card->asking_price, 2) : 'Trade' }}</p>
                    @if ($this->canMakeOffer)
                        <button type="button" wire:click="$toggle('offerFormOpen')" class="text-xs font-semibold text-[#CB504B] hover:underline">Make an offer</button>
                    @endif
                @elseif ($this->conversation->offers->contains(fn ($offer) => in_array($offer->status->value, ['accepted', 'completed'], true)))
                    <p class="text-xs font-semibold text-green-700">Deal agreed</p>
                @else
                    <p class="text-xs font-semibold text-gray-400">No longer listed</p>
                @endif
            </div>
        </div>
    @endif

    {{-- Offer form --}}
    @if ($offerFormOpen && $this->canMakeOffer)
        <form wire:submit="makeOffer" class="bg-white border border-gray-200 rounded-xl p-4 mb-4 space-y-3">
            <div class="inline-flex rounded-lg border border-gray-200 p-0.5 bg-gray-50">
                <button type="button" wire:click="$set('offerType', 'cash')" class="px-3 py-1 text-sm rounded-md {{ $offerType === 'cash' ? 'bg-white shadow-sm font-semibold' : 'text-gray-500' }}">Cash</button>
                <button type="button" wire:click="$set('offerType', 'trade')" class="px-3 py-1 text-sm rounded-md {{ $offerType === 'trade' ? 'bg-white shadow-sm font-semibold' : 'text-gray-500' }}">Trade</button>
            </div>
            @if ($offerType === 'cash')
                <div>
                    <label for="offer-amount" class="block text-xs font-semibold text-gray-600 mb-1">Amount</label>
                    <div class="flex items-center gap-2">
                        <span class="text-gray-500">$</span>
                        <input id="offer-amount" type="number" step="0.01" min="0" wire:model="offerAmount" class="w-40 rounded-lg border border-gray-300 px-3 py-2 text-sm" />
                    </div>
                    @error('offerAmount') <p class="text-xs text-red-600 mt-1">{{ $message }}</p> @enderror
                </div>
            @endif
            <div>
                <label for="offer-note" class="block text-xs font-semibold text-gray-600 mb-1">{{ $offerType === 'trade' ? 'What would you trade?' : 'Note (optional)' }}</label>
                <input id="offer-note" type="text" wire:model="offerNote" maxlength="500" class="w-full rounded-lg border border-gray-300 px-3 py-2 text-sm"
                       placeholder="{{ $offerType === 'trade' ? 'e.g. 1990 Upper Deck Griffey #156' : 'e.g. Shipping in a toploader' }}" />
                @error('offerNote') <p class="text-xs text-red-600 mt-1">{{ $message }}</p> @enderror
            </div>
            <div class="flex gap-2">
                <button type="submit" class="px-4 py-2 text-sm font-semibold text-white rounded-lg" style="background-color:#D93C3F;">Send offer</button>
                <button type="button" wire:click="$set('offerFormOpen', false)" class="px-4 py-2 text-sm text-gray-500">Cancel</button>
            </div>
        </form>
    @endif

    {{-- Timeline --}}
    <div class="space-y-3 mb-4">
        @forelse ($this->timeline as $entry)
            @if ($entry['kind'] === 'message')
                @php $message = $entry['item']; $mine = $message->user_id === auth()->id(); @endphp
                <div wire:key="message-{{ $message->id }}" class="flex {{ $mine ? 'justify-end' : 'justify-start' }}">
                    <div class="max-w-[80%] rounded-2xl px-4 py-2 text-sm {{ $mine ? 'bg-[#D93C3F] text-white rounded-br-sm' : 'bg-gray-100 text-gray-900 rounded-bl-sm' }}">
                        <p class="whitespace-pre-line break-words">{{ $message->body }}</p>
                        <p class="text-[10px] mt-1 {{ $mine ? 'text-white/70' : 'text-gray-400' }}">{{ $message->created_at->format('M j, g:i a') }}</p>
                    </div>
                </div>
            @else
                @php $offer = $entry['item']; $fromMe = $offer->from_user_id === auth()->id(); $toMe = $offer->to_user_id === auth()->id(); @endphp
                <div wire:key="offer-{{ $offer->id }}" class="border border-gray-200 bg-white rounded-xl p-4">
                    <div class="flex items-center justify-between gap-3">
                        <p class="text-xs font-semibold uppercase tracking-widest text-gray-400">
                            {{ $fromMe ? 'Your' : $offer->fromUser->name . "'s" }} {{ strtolower($offer->type->label()) }}
                        </p>
                        <span class="text-[10px] font-semibold rounded-full px-2 py-0.5 {{ $offer->status->badgeClasses() }}">{{ $offer->status->label() }}</span>
                    </div>
                    <p class="text-lg font-bold text-gray-900 mt-1">{{ $offer->summary() }}</p>
                    <div class="flex flex-wrap gap-2 mt-3">
                        @if ($offer->status === $pending && $toMe)
                            <button type="button" wire:click="respond({{ $offer->id }}, 'accept')" class="px-3 py-1.5 text-xs font-semibold text-white rounded-lg bg-green-600 hover:bg-green-700">Accept</button>
                            <button type="button" wire:click="respond({{ $offer->id }}, 'decline')" class="px-3 py-1.5 text-xs font-semibold border border-gray-300 rounded-lg hover:bg-gray-50">Decline</button>
                        @elseif ($offer->status === $pending && $fromMe)
                            <button type="button" wire:click="respond({{ $offer->id }}, 'withdraw')" class="px-3 py-1.5 text-xs font-semibold border border-gray-300 rounded-lg hover:bg-gray-50">Withdraw</button>
                        @elseif ($offer->status === $accepted && $toMe)
                            <p class="text-xs text-gray-500 w-full">Agree shipping details below, then mark it shipped once the card is in the mail.</p>
                            <button type="button" wire:click="respond({{ $offer->id }}, 'complete')" class="px-3 py-1.5 text-xs font-semibold text-white rounded-lg" style="background-color:#D93C3F;">Mark as shipped</button>
                        @elseif ($offer->status === $accepted && $fromMe)
                            <p class="text-xs text-gray-500">Accepted. Share your shipping address below; the seller will mark it shipped.</p>
                        @endif
                    </div>
                    @if ($offer->status->value === 'completed')
                        @php $myReview = $offer->reviews->firstWhere('reviewer_id', auth()->id()); $theirReview = $offer->reviews->firstWhere('reviewer_id', '!=', auth()->id()); @endphp
                        <div class="mt-3 pt-3 border-t border-gray-100 space-y-2">
                            @if ($theirReview)
                                <p class="text-xs text-gray-600"><span class="font-semibold">{{ $this->other?->name }} rated you {{ $theirReview->rating }}/5</span>@if ($theirReview->comment): "{{ $theirReview->comment }}"@endif</p>
                            @endif
                            @if ($myReview)
                                <p class="text-xs text-gray-600"><span class="font-semibold">You rated this deal {{ $myReview->rating }}/5</span>@if ($myReview->comment): "{{ $myReview->comment }}"@endif</p>
                            @else
                                <form wire:submit="review({{ $offer->id }})" class="space-y-2">
                                    <p class="text-xs font-semibold text-gray-600">How did it go with {{ $this->other?->name }}?</p>
                                    <div class="flex gap-1" role="radiogroup" aria-label="Rating">
                                        @foreach (range(1, 5) as $stars)
                                            <button type="button" wire:click="$set('reviewRatings.{{ $offer->id }}', {{ $stars }})" role="radio"
                                                    aria-checked="{{ ($reviewRatings[$offer->id] ?? 0) == $stars ? 'true' : 'false' }}" aria-label="{{ $stars }} out of 5"
                                                    class="{{ ($reviewRatings[$offer->id] ?? 0) >= $stars ? 'text-amber-400' : 'text-gray-300 hover:text-amber-300' }}">
                                                <x-heroicon-s-star class="size-6" />
                                            </button>
                                        @endforeach
                                    </div>
                                    @error("reviewRatings.{$offer->id}") <p class="text-xs text-red-600">{{ $message }}</p> @enderror
                                    <input type="text" wire:model="reviewComments.{{ $offer->id }}" maxlength="500" placeholder="Optional comment" class="w-full rounded-lg border border-gray-300 px-3 py-2 text-sm" />
                                    <button type="submit" class="px-3 py-1.5 text-xs font-semibold text-white rounded-lg" style="background-color:#D93C3F;">Leave review</button>
                                </form>
                            @endif
                        </div>
                    @endif
                </div>
            @endif
        @empty
            <p class="text-sm text-gray-400 text-center py-8">Say hello to start the conversation.</p>
        @endforelse
    </div>

    {{-- Composer --}}
    @if ($error)
        <p role="alert" class="mb-3 rounded-lg bg-red-50 px-4 py-3 text-sm text-red-700">{{ $error }}</p>
    @endif

    @if ($this->standingNotice)
        <p class="py-6 text-center text-sm text-gray-700">{{ $this->standingNotice }}</p>
    @elseif (! auth()->user()->messaging_rules_accepted_at)
        <div class="rounded-2xl border border-gray-200 bg-white p-5">
            <h2 class="font-sans text-lg font-bold tracking-normal text-gray-900">Messaging rules</h2>
            <x-messaging-rules class="mt-3" />
            <button type="button" wire:click="acceptRules" class="mt-4 px-4 py-2.5 text-sm font-semibold text-white rounded-xl bg-[#D93C3F] hover:bg-[#bf3033]">I'm {{ config('messaging.minimum_age') }} or older and I agree</button>
        </div>
    @elseif ($this->hasBlockedOther)
        <p class="py-6 text-center text-sm text-gray-600">You blocked {{ $this->other->name }}. Unblock them to send a message.</p>
    @else
    <form wire:submit="send" class="flex items-end gap-2 sticky bottom-0 bg-white py-3">
        <label for="message-body" class="sr-only">Message</label>
        <textarea id="message-body" wire:model="body" rows="2" maxlength="2000"
                  class="flex-1 rounded-xl border border-gray-300 px-3 py-2 text-sm resize-none" placeholder="Write a message…"></textarea>
        <button type="submit" class="px-4 py-2.5 text-sm font-semibold text-white rounded-xl shrink-0" style="background-color:#D93C3F;">Send</button>
    </form>
    <p class="text-xs text-gray-500">Text only. Never share passwords or codes, and never pay with gift cards or crypto.</p>
    @endif
    @error('body') <p class="text-xs text-red-600">{{ $message }}</p> @enderror
</div>
