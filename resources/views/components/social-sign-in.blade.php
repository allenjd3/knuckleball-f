@php
    $providers = \App\Enums\SocialProvider::enabled();
@endphp

@if ($providers)
    <div {{ $attributes->merge(['class' => 'space-y-3']) }}>
        @foreach ($providers as $provider)
            <a href="{{ route('social.redirect', $provider) }}"
               class="flex w-full items-center justify-center rounded-lg px-4 py-2.5 text-sm font-semibold transition-colors {{ $provider === \App\Enums\SocialProvider::Apple ? 'bg-black text-white hover:bg-gray-800' : 'border border-gray-300 bg-white text-gray-800 hover:bg-gray-50' }}">
                Continue with {{ $provider->label() }}
            </a>
        @endforeach
        <p class="text-center text-xs text-gray-500">or use your email</p>
    </div>
@endif
