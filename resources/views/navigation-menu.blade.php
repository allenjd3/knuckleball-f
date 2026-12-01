<nav x-data="{ open: false }" class="{{ request()->routeIs('home') ? 'bg-[#CB504B]' : 'bg-white border-b border-gray-100' }}">
    @php
        $isLanding = request()->routeIs('home');
        $isOwnCollection = auth()->check() && request()->routeIs('users.profile') && request('tab') === 'collection' && (request()->route('user')?->slug ?? request()->route('user')) === auth()->user()->slug;
        $primaryLinks = [
            ['label' => __('Feed'), 'url' => route('users.feed'), 'active' => request()->routeIs('users.feed', 'users.trending')],
            ['label' => __('TTM Database'), 'url' => route('players.index'), 'active' => request()->routeIs('players.*', 'teams.*', 'categories.*')],
            ['label' => __('My Collection'), 'url' => route('collection.index'), 'active' => $isOwnCollection && request('view') !== 'sets'],
            ['label' => __('My Sets'), 'url' => route('collection.index', ['view' => 'sets']), 'active' => request()->routeIs('sets.*') || ($isOwnCollection && request('view') === 'sets')],
            ['label' => __('My Packs'), 'url' => route('packs.index'), 'active' => request()->routeIs('packs.*')],
        ];
        $searchPlaceholder = __('Search :count players, sets, or coaches...', ['count' => app(\App\Services\HomepageService::class)->stats()['profiles']]);
        $canAddItems = auth()->user()?->can('create', \App\Models\UserCard::class);
        $unreadMessages = auth()->user()?->unreadConversationsCount();
        $canAccessPanel = auth()->user()?->isSuperAdmin() || auth()->user()?->isEditor();
    @endphp

    <div class="max-w-7xl mx-auto px-4 sm:px-6 lg:px-8">
        <div class="flex items-center justify-between gap-4 h-16">
            <a href="{{ route('home') }}" class="shrink-0 flex items-center gap-2" aria-label="{{ __('Knuckleball home') }}">
                @unless ($isLanding)
                    <img src="{{ asset('favicon-32x32.png') }}" alt="" class="size-7" />
                @endunless
                <span style="--color-600: var(--primary-600)" class="font-display text-2xl tracking-tight {{ $isLanding ? 'text-white' : 'text-custom-600' }}">Knuckleball</span>
            </a>

            <div class="hidden xl:flex items-center gap-5 whitespace-nowrap">
                @foreach ($primaryLinks as $link)
                    @if ($isLanding)
                        <a href="{{ $link['url'] }}" class="text-sm font-semibold uppercase text-white underline-offset-8 hover:underline">{{ $link['label'] }}</a>
                    @else
                        <x-nav-link href="{{ $link['url'] }}" :active="$link['active']">
                            {{ $link['label'] }}
                        </x-nav-link>
                    @endif
                @endforeach
            </div>

            <div class="hidden xl:flex items-center gap-3 min-w-0">
                @unless ($isLanding)
                <button
                    type="button"
                    @click="window.dispatchEvent(new CustomEvent('open-search'))"
                    class="flex items-center gap-2 h-9 w-56 px-3 rounded-full border text-sm transition-colors {{ $isLanding ? 'border-white/50 text-white hover:bg-white/10' : 'border-gray-200 text-gray-500 hover:bg-gray-50' }}"
                    aria-label="{{ $searchPlaceholder }}"
                    title="{{ $searchPlaceholder }}"
                >
                    <x-heroicon-o-magnifying-glass class="size-4 shrink-0" />
                    <span class="truncate">{{ $searchPlaceholder }}</span>
                </button>
                @endunless

                @auth
                    @if ($canAddItems)
                        <button
                            type="button"
                            @click="$dispatch('open-add-item')"
                            class="shrink-0 inline-flex items-center gap-1 h-9 px-3 rounded-full text-sm font-semibold whitespace-nowrap transition-colors {{ $isLanding ? 'bg-white text-[#B23F3A] hover:bg-gray-100' : 'bg-[#D93C3F] text-white hover:bg-[#bf3033]' }}"
                        >
                            <x-heroicon-o-plus class="size-4" />
                            {{ __('Add Item') }}
                        </button>
                    @endif

                    <div class="{{ $isLanding ? 'rounded-full bg-white' : '' }}">@livewire('notification-bell')</div>

                    <x-dropdown align="right" width="48">
                        <x-slot name="trigger">
                            <button type="button" class="flex items-center gap-1.5 rounded-full focus:outline-hidden focus-visible:ring-2 focus-visible:ring-[#D93C3F]" aria-label="{{ __('Account menu') }}">
                                <img class="size-8 rounded-full object-cover" src="{{ Auth::user()->profile_photo_url }}" alt="" />
                                @if (Auth::user()->isPro())
                                    <span class="rounded-full bg-[#D93C3F] px-2 py-0.5 text-[11px] font-bold text-white">Pro</span>
                                @endif
                            </button>
                        </x-slot>

                        <x-slot name="content">
                            <div class="block px-4 py-2 text-xs text-gray-400">
                                {{ __('Manage Account') }}
                            </div>

                            <x-dropdown-link href="{{ route('users.profile', Auth::user()) }}">{{ __('Profile') }}</x-dropdown-link>
                            <x-dropdown-link href="{{ route('users.profile', ['user' => Auth::user(), 'tab' => 'returns']) }}">{{ __('My Returns') }}</x-dropdown-link>
                            <x-dropdown-link href="{{ route('profile.show') }}">{{ __('Settings') }}</x-dropdown-link>
                            <x-dropdown-link href="{{ route('messages.index') }}">
                                {{ __('Messages') }}
                                @if ($unreadMessages)
                                    <span class="ml-1 inline-flex min-w-5 h-5 px-1.5 rounded-full bg-[#D93C3F] text-white text-xs font-bold items-center justify-center">{{ $unreadMessages }}</span>
                                @endif
                            </x-dropdown-link>
                            <x-dropdown-link href="{{ route('print.index') }}">
                                {{ __('Print Envelopes') }}
                                @unless (Auth::user()->isPro())
                                    <span class="ml-1 text-[10px] font-black text-white bg-[#D93C3F] rounded-full px-1.5 py-0.5">Pro</span>
                                @endunless
                            </x-dropdown-link>
                            <x-dropdown-link href="{{ route('billing.index') }}">{{ __('Billing & Listings') }}</x-dropdown-link>

                            @if (Laravel\Jetstream\Jetstream::hasApiFeatures())
                                <x-dropdown-link href="{{ route('api-tokens.index') }}">{{ __('API Tokens') }}</x-dropdown-link>
                            @endif

                            @if ($canAccessPanel)
                                <x-dropdown-link href="{{ route('filament.cp.pages.dashboard') }}">{{ __('Admin Panel') }}</x-dropdown-link>
                            @endif

                            <div class="border-t border-gray-200"></div>

                            <form method="POST" action="{{ route('logout') }}" x-data>
                                @csrf

                                <x-dropdown-link href="{{ route('logout') }}" @click.prevent="$root.submit();">
                                    {{ __('Log Out') }}
                                </x-dropdown-link>
                            </form>
                        </x-slot>
                    </x-dropdown>
                @else
                    <a href="{{ route('login') }}" class="text-sm font-semibold whitespace-nowrap {{ $isLanding ? 'text-white hover:underline' : 'text-gray-700 hover:text-[#D93C3F]' }}">{{ __('Log In') }}</a>
                    <a href="{{ route('register') }}" class="inline-flex items-center h-9 px-4 rounded-full text-sm font-semibold whitespace-nowrap transition-colors {{ $isLanding ? 'bg-white text-[#B23F3A] hover:bg-gray-100' : 'bg-[#D93C3F] text-white hover:bg-[#bf3033]' }}">{{ __('Start Collecting Free') }}</a>
                @endauth
            </div>

            <button
                type="button"
                @click="open = ! open"
                :aria-expanded="open"
                aria-controls="mobile-navigation"
                aria-label="{{ __('Toggle navigation') }}"
                class="xl:hidden inline-flex items-center justify-center size-11 -me-2 rounded-md {{ $isLanding ? 'text-white hover:bg-white/10' : 'text-gray-500 hover:bg-gray-100' }}"
            >
                <x-heroicon-o-bars-3 class="size-6" x-show="! open" />
                <x-heroicon-o-x-mark class="size-6" x-show="open" x-cloak />
            </button>
        </div>
    </div>

    <div id="mobile-navigation" x-show="open" x-cloak class="xl:hidden bg-white border-t border-gray-100">
        <div class="px-4 pt-3">
            <button
                type="button"
                @click="open = false; window.dispatchEvent(new CustomEvent('open-search'))"
                class="flex items-center gap-2 w-full px-3 py-2.5 text-sm text-gray-500 border border-gray-200 rounded-full"
            >
                <x-heroicon-o-magnifying-glass class="size-4 shrink-0" />
                <span class="truncate">{{ $searchPlaceholder }}</span>
            </button>
        </div>

        <div class="py-3 space-y-1">
            @foreach ($primaryLinks as $link)
                <x-responsive-nav-link href="{{ $link['url'] }}" :active="$link['active']">
                    {{ $link['label'] }}
                </x-responsive-nav-link>
            @endforeach
        </div>

        <div class="py-3 border-t border-gray-200">
            @auth
                @if ($canAddItems)
                    <div class="px-4 pb-3">
                        <button type="button" @click="open = false; $dispatch('open-add-item')" class="flex items-center justify-center gap-1 w-full py-2.5 rounded-full bg-[#D93C3F] text-sm font-semibold text-white">
                            <x-heroicon-o-plus class="size-4" />
                            {{ __('Add Item') }}
                        </button>
                    </div>
                @endif

                <div class="flex items-center gap-3 px-4 pb-2">
                    <img class="size-10 rounded-full object-cover" src="{{ Auth::user()->profile_photo_url }}" alt="" />
                    <div class="min-w-0">
                        <div class="flex items-center gap-2 font-medium text-gray-800">
                            <span class="truncate">{{ Auth::user()->name }}</span>
                            @if (Auth::user()->isPro())
                                <span class="rounded-full bg-[#D93C3F] px-2 py-0.5 text-[11px] font-bold text-white">Pro</span>
                            @endif
                        </div>
                        <div class="text-sm text-gray-500 truncate">{{ Auth::user()->email }}</div>
                    </div>
                </div>

                <x-responsive-nav-link href="{{ route('users.profile', Auth::user()) }}" :active="request()->routeIs('users.profile')">{{ __('Profile') }}</x-responsive-nav-link>
                <x-responsive-nav-link href="{{ route('users.profile', ['user' => Auth::user(), 'tab' => 'returns']) }}">{{ __('My Returns') }}</x-responsive-nav-link>
                <x-responsive-nav-link href="{{ route('messages.index') }}" :active="request()->routeIs('messages.*')">
                    {{ __('Messages') }}
                    @if ($unreadMessages)
                        <span class="ml-1 text-sm font-bold text-[#D93C3F]">{{ $unreadMessages }}</span>
                    @endif
                </x-responsive-nav-link>
                <x-responsive-nav-link href="{{ route('print.index') }}" :active="request()->routeIs('print.*')">{{ __('Print Envelopes') }}</x-responsive-nav-link>
                <x-responsive-nav-link href="{{ route('profile.show') }}" :active="request()->routeIs('profile.show')">{{ __('Settings') }}</x-responsive-nav-link>
                <x-responsive-nav-link href="{{ route('billing.index') }}" :active="request()->routeIs('billing.index')">{{ __('Billing & Listings') }}</x-responsive-nav-link>

                @if (Laravel\Jetstream\Jetstream::hasApiFeatures())
                    <x-responsive-nav-link href="{{ route('api-tokens.index') }}" :active="request()->routeIs('api-tokens.index')">{{ __('API Tokens') }}</x-responsive-nav-link>
                @endif

                @if ($canAccessPanel)
                    <x-responsive-nav-link href="{{ route('filament.cp.pages.dashboard') }}" :active="request()->routeIs('filament.cp.pages.dashboard')">{{ __('Admin Panel') }}</x-responsive-nav-link>
                @endif

                <form method="POST" action="{{ route('logout') }}" x-data>
                    @csrf

                    <x-responsive-nav-link href="{{ route('logout') }}" @click.prevent="$root.submit();">
                        {{ __('Log Out') }}
                    </x-responsive-nav-link>
                </form>
            @else
                <div class="grid grid-cols-2 gap-3 px-4">
                    <a href="{{ route('login') }}" class="py-2.5 rounded-full border border-gray-300 text-center text-sm font-semibold text-gray-800">{{ __('Log In') }}</a>
                    <a href="{{ route('register') }}" class="py-2.5 rounded-full bg-[#D93C3F] text-center text-sm font-semibold text-white">{{ __('Start Collecting Free') }}</a>
                </div>
            @endauth
        </div>
    </div>

    @auth
        @livewire('add-collection-item')
    @endauth

    @livewire('global-search')
</nav>
