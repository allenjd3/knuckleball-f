@php
    $landingImage = fn (string $name): string => asset("images/landing/{$name}.jpg");
    $startUrl = auth()->check() ? route('collection.index') : route('register');
@endphp

@push('page-title')The Modern Home for TTM Autographs | @endpush

@push('head')
    <meta name="description" content="Search the TTM Database, track your sends and sets, and preserve the story behind every signature." />
    <link rel="canonical" href="{{ route('home') }}" />
    <link href="https://fonts.bunny.net/css?family=inter:800,900&display=swap" rel="stylesheet" />
    <script>
        (function(w,d,e,u,f,l,n){w[f]=w[f]||function(){(w[f].q=w[f].q||[])
        .push(arguments);},l=d.createElement(e),l.async=1,l.src=u,
        n=d.getElementsByTagName(e)[0],n.parentNode.insertBefore(l,n);})
        (window,document,'script','https://assets.mailerlite.com/js/universal.js','ml');
        ml('account', '1340045');
    </script>
@endpush

<x-app-layout>
    {{-- Hero --}}
    <section class="relative overflow-hidden bg-[#CB504B] text-white">
        <div class="max-w-7xl mx-auto px-4 sm:px-6 lg:px-8 pt-12 pb-24 lg:pt-16 lg:pb-28 grid lg:grid-cols-[1.1fr_1fr] gap-16 items-center">
            <div class="min-w-0">
                <p class="inline-block rounded-full border border-white/40 bg-white/10 px-4 py-1.5 text-[0.6875rem] sm:text-xs font-bold tracking-wide sm:tracking-wider leading-relaxed">
                    {{ $stats['profiles'] }} PROFILES &bull; SCAN YOUR JUNK WAX &bull; <span class="whitespace-nowrap">TRACK YOUR COLLECTION</span>
                </p>
                <h1 class="mt-7 font-sans font-black uppercase tracking-tighter leading-[0.94] text-[2.75rem] sm:text-6xl xl:text-7xl">
                    <span class="block">Legends on cardboard.</span>
                    <span class="block text-balance">Stories in the ink.</span>
                </h1>
                <p class="mt-7 max-w-xl text-lg lg:text-xl font-medium leading-relaxed text-white/90">
                    The modern home for Through-The-Mail autographs, set builders, and real collectors. Find a signer, scan your cards, track every send, and keep the story.
                </p>

                <form action="{{ route('players.index') }}" method="GET" role="search" class="mt-9 max-w-xl flex flex-col sm:flex-row gap-2 rounded-3xl sm:rounded-full bg-white p-2 shadow-xl">
                    <label for="hero-search" class="sr-only">Search the TTM Database</label>
                    <input
                        id="hero-search"
                        type="search"
                        name="search"
                        required
                        placeholder="Mark Grace, 1989 Donruss..."
                        class="flex-1 min-w-0 rounded-full border-0 bg-transparent px-5 py-3 text-lg text-gray-900 placeholder-gray-500 focus:ring-2 focus:ring-gray-900"
                    />
                    <button type="submit" class="rounded-full bg-[#111827] px-7 py-3.5 text-base font-bold text-white hover:bg-black transition-colors">Search TTM</button>
                </form>
                <a href="{{ $startUrl }}" class="mt-5 inline-block font-semibold underline decoration-white/50 underline-offset-4 hover:decoration-white">
                    Or start cataloging your collection free -&gt;
                </a>
            </div>

            <div class="mx-auto w-full max-w-md rotate-2 rounded-xl bg-white p-5 text-gray-900 shadow-2xl transition-transform duration-500 hover:rotate-0 motion-reduce:transition-none">
                <div class="flex items-center gap-3">
                    <span class="relative flex size-10 shrink-0 items-center justify-center rounded-full bg-[#CB504B] text-white">
                        RN
                        <span class="absolute -bottom-1 -right-1 rounded-full bg-white p-0.5"><x-heroicon-o-trophy class="size-3 text-[#CB504B]" /></span>
                    </span>
                    <div>
                        <p class="text-sm text-gray-500"><span class="font-semibold text-gray-900">@raulnino</span> got a return from <span class="font-semibold text-gray-900">Rollie Fingers</span></p>
                        <p class="mt-1 text-xs text-gray-500">Turnaround: <span class="font-semibold text-gray-900">14 Days</span></p>
                    </div>
                </div>
                <div class="mt-4 flex aspect-[3/4] items-center justify-center rounded-lg border border-gray-200 bg-gray-50 p-2">
                    <img src="{{ $landingImage('rollie-fingers') }}" width="836" height="1200" alt="Rollie Fingers Brewers card signed in blue ink" class="h-full w-full rounded object-contain" />
                </div>
                <div class="mt-4 flex gap-2 border-t border-gray-100 pt-4 text-sm">
                    <span class="rounded bg-red-50 px-2 py-1 font-medium text-[#B23F3A]">🔥 12</span>
                    <span class="rounded bg-gray-50 px-2 py-1 text-gray-600">🤩 4</span>
                </div>
            </div>
        </div>
    </section>

    {{-- Live ticker --}}
    @if ($tickerItems)
        <div class="overflow-hidden whitespace-nowrap bg-[#111827] py-3.5 text-sm text-white" aria-label="Latest activity">
            <div class="landing-ticker inline-flex">
                @foreach ([false, true] as $isCopy)
                    <div class="flex shrink-0" @if ($isCopy) aria-hidden="true" @endif>
                        @foreach ($tickerItems as $item)
                            <span class="px-6">
                                <span class="font-bold">{{ $item['isReturn'] ? '🔥 Mail day for @' . $item['slug'] . ':' : '📬 @' . $item['slug'] . ' sent:' }}</span>
                                <span class="text-gray-300">{{ $item['player'] }}{{ $item['isReturn'] && $item['days'] ? ' (' . $item['days'] . ' Days)' : '' }}</span>
                            </span>
                        @endforeach
                    </div>
                @endforeach
            </div>
        </div>
    @endif

    {{-- Scanning --}}
    <section id="scan" class="overflow-hidden bg-[#F6EFE3] scroll-mt-16">
        <div class="max-w-7xl mx-auto px-4 sm:px-6 lg:px-8 pt-20 lg:pt-28 grid lg:grid-cols-2 gap-14 items-center">
            <div class="pb-4 lg:pb-28">
                <h2 class="font-sans font-black tracking-tighter leading-none text-4xl sm:text-6xl text-gray-900 text-balance">Got a closet full of junk wax? Scan it.</h2>
                <p class="mt-6 max-w-lg text-lg sm:text-xl leading-relaxed text-gray-700">Point your phone at a card. Knuckleball names the player, finds the set, flags your duplicates, and files it in My Collection.</p>
                <div class="mt-9">
                    @if ($appStoreUrl = config('knuckleball.app_store_url'))
                        <a href="{{ $appStoreUrl }}" class="inline-flex items-center gap-3 whitespace-nowrap rounded-full bg-[#111827] px-6 sm:px-8 py-4 text-base sm:text-lg font-bold text-white hover:bg-black transition-colors">
                            <x-heroicon-o-device-phone-mobile class="size-6" />
                            Get it on the App Store
                        </a>
                    @else
                        <span class="inline-flex items-center gap-3 whitespace-nowrap rounded-full border-2 border-[#111827] px-6 sm:px-8 py-4 text-base sm:text-lg font-bold text-[#111827]">
                            <x-heroicon-o-device-phone-mobile class="size-6" />
                            Coming soon to the App Store
                        </span>
                    @endif
                </div>
            </div>

            <div class="mx-auto w-full max-w-xs" role="img" aria-label="The Knuckleball app identifying a signed Mark Grace card">
                <div class="rounded-t-[3rem] border-x-[10px] border-t-[10px] border-[#111827] bg-[#1F2937] px-5 pt-5 shadow-2xl">
                    <div class="mx-auto h-5 w-24 rounded-full bg-[#111827]"></div>
                    <div class="relative mx-auto mt-8 w-52 p-4">
                        <span class="absolute left-0 top-0 size-9 rounded-tl-xl border-l-4 border-t-4 border-white"></span>
                        <span class="absolute right-0 top-0 size-9 rounded-tr-xl border-r-4 border-t-4 border-white"></span>
                        <span class="absolute bottom-0 left-0 size-9 rounded-bl-xl border-b-4 border-l-4 border-white"></span>
                        <span class="absolute bottom-0 right-0 size-9 rounded-br-xl border-b-4 border-r-4 border-white"></span>
                        <img src="{{ $landingImage('mark-grace') }}" width="600" height="864" loading="lazy" alt="" class="w-full rounded" />
                    </div>
                    <div class="-mx-5 mt-8 rounded-t-3xl bg-white p-5 pb-7">
                        <div class="flex items-center justify-between gap-3">
                            <div class="min-w-0">
                                <p class="text-xl font-black tracking-tight text-gray-900">Mark Grace</p>
                                <p class="text-sm text-gray-600">1989 Donruss Diamond Kings</p>
                            </div>
                            <x-heroicon-s-check-circle class="size-10 shrink-0 text-green-600" />
                        </div>
                        <p class="mt-4 rounded-full bg-[#C0453F] py-3 text-center font-bold text-white">Added to My Collection</p>
                    </div>
                </div>
            </div>
        </div>
    </section>

    {{-- Collectors, not flippers --}}
    <section id="features" class="bg-white scroll-mt-16">
        <div class="max-w-7xl mx-auto px-4 sm:px-6 lg:px-8 py-20 lg:py-28">
            <h2 class="font-sans font-black tracking-tighter leading-none text-4xl sm:text-6xl text-gray-900 text-balance">Built for collectors, not flippers.</h2>
            <div class="mt-14 grid lg:grid-cols-3 gap-6">
                <article class="flex flex-col overflow-hidden rounded-3xl bg-[#F6EFE3]">
                    <div class="flex justify-center px-8 pt-10">
                        <x-heroicon-s-clipboard-document-check class="size-24 text-[#CB504B]" aria-hidden="true" />
                    </div>
                    <div class="p-8 pt-7">
                        <h3 class="font-sans font-black tracking-tight text-2xl text-gray-900">Set Completion Over Stock Tickers</h3>
                        <p class="mt-3 text-gray-700">We don't nag you about daily eBay floor prices. Track your 1989 Donruss or Diamond Kings checklist card by card, and see what you still need signed.</p>
                    </div>
                </article>
                <article class="flex flex-col overflow-hidden rounded-3xl bg-[#111827] text-white">
                    <div class="flex justify-center px-8 pt-10">
                        <x-heroicon-s-archive-box class="size-24 text-[#E8736D]" aria-hidden="true" />
                    </div>
                    <div class="p-8 pt-7">
                        <h3 class="font-sans font-black tracking-tight text-2xl">Every Artifact Welcome</h3>
                        <p class="mt-3 text-gray-300">Whether you're mailing vintage Topps cards, chasing signed coach business cards, or collecting municipal police patches, keep them all in one collection.</p>
                    </div>
                </article>
                <article class="flex flex-col overflow-hidden rounded-3xl bg-[#CB504B] text-white">
                    <div class="flex justify-center px-8 pt-10">
                        <x-heroicon-s-paper-airplane class="size-24 text-white" aria-hidden="true" />
                    </div>
                    <div class="p-8 pt-7">
                        <h3 class="font-sans font-black tracking-tight text-2xl">Shareable Packs &amp; Maildays</h3>
                        <p class="mt-3 text-white/90">Turn your best returns into clean, shareable Mailday Story Cards and curated Packs, built to show off the story in the ink, not just a slab grade.</p>
                    </div>
                </article>
            </div>
        </div>
    </section>

    {{-- Free --}}
    <section class="bg-gray-50">
        <div class="max-w-4xl mx-auto px-4 sm:px-6 py-20 lg:py-28 text-center">
            <span class="inline-flex size-20 items-center justify-center rounded-full bg-green-100 text-4xl font-black text-green-700">$0</span>
            <p class="mt-7 text-sm font-bold uppercase tracking-widest text-[#B23F3A]">The TTM Database</p>
            <h2 class="mt-3 font-sans font-black tracking-tighter leading-none text-4xl sm:text-6xl text-gray-900 text-balance">No Paywalls for Outdated Data.</h2>
            <p class="mx-auto mt-6 max-w-2xl text-lg sm:text-xl leading-relaxed text-gray-600">Search all {{ $stats['profiles'] }} profiles in the TTM Database free. Mailing addresses, fees, and real returns come with your free account, so save your money for stamps and top loaders.</p>
            <div class="mt-10 flex flex-col sm:flex-row justify-center gap-3">
                <a href="{{ route('players.index') }}" class="rounded-full border-2 border-transparent bg-[#C0453F] px-9 py-4 text-lg font-bold text-white shadow-lg hover:bg-[#A53832] transition-colors">Search the TTM Database</a>
                @guest
                    <a href="{{ route('register') }}" class="rounded-full border-2 border-gray-900 px-9 py-4 text-lg font-bold text-gray-900 hover:bg-gray-900 hover:text-white transition-colors">Create Free Account</a>
                @endguest
            </div>
        </div>
    </section>
</x-app-layout>
