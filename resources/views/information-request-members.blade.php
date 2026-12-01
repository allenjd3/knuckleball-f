<div class="space-y-3">
    @foreach ($members as $member)
        <div>
            <p class="text-sm font-medium">{{ $member->name }}</p>
            @if ($member->pivot->note)
                <p class="text-sm text-gray-500">{{ $member->pivot->note }}</p>
            @endif
        </div>
    @endforeach
</div>
