<div class="space-y-4 text-sm">
    <p><span class="font-semibold">{{ $report->reason->label() }}</span>@if ($report->details): {{ $report->details }}@endif</p>

    <ul class="max-h-96 space-y-2 overflow-y-auto">
        @forelse ($report->transcript as $message)
            <li class="rounded-lg border border-gray-200 p-3 {{ $message['user_id'] === $report->reported_user_id ? 'bg-red-50' : '' }}">
                <p class="text-xs text-gray-500">{{ $message['name'] ?? 'Deleted account' }}, {{ \Illuminate\Support\Carbon::parse($message['sent_at'])->format('M j, Y g:i A') }}@if (! empty($message['refused'])) (refused: {{ $message['refused'] }})@endif</p>
                <p class="whitespace-pre-line break-words">{{ $message['body'] }}</p>
            </li>
        @empty
            <li class="text-gray-500">No messages were sent before this report.</li>
        @endforelse
    </ul>

    @php
        $strikes = $report->reportedUser?->messageStrikes()->latest()->limit(10)->get() ?? collect();
        $history = $report->reportedUser?->moderationActions()->with('admin')->latest()->limit(5)->get() ?? collect();
    @endphp

    @if ($strikes->isNotEmpty())
        <div>
            <p class="font-semibold">Refused messages from this member</p>
            <ul class="mt-1 space-y-1">
                @foreach ($strikes as $strike)
                    <li class="break-words">{{ $strike->created_at->format('M j') }}, {{ $strike->violation->label() }}: {{ $strike->excerpt }}</li>
                @endforeach
            </ul>
        </div>
    @endif

    @if ($history->isNotEmpty())
        <div>
            <p class="font-semibold">History</p>
            <ul class="mt-1 space-y-1">
                @foreach ($history as $entry)
                    <li>{{ $entry->created_at->format('M j, Y') }}: {{ $entry->action }} by {{ $entry->admin?->name ?? 'the system' }}{{ $entry->note ? ', ' . $entry->note : '' }}</li>
                @endforeach
            </ul>
        </div>
    @endif

    @if ($report->resolved_at)
        <p class="text-gray-500">Resolved {{ $report->resolved_at->format('M j, Y') }} by {{ $report->resolvedBy?->name ?? 'a former admin' }}.</p>
    @endif
</div>
