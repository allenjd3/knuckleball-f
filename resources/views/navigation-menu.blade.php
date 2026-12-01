<nav x-data="{ open: false }" class="bg-white border-b border-gray-100">
    <!-- Primary Navigation Menu -->
    <div class="max-w-6xl mx-auto px-4 sm:px-6 lg:px-8">
        <div class="flex justify-between h-16">
                <!-- Logo -->
                <div class="shrink-0 flex items-center">
                    <a href="{{ route('players.index') }}" class="font-bold">
                        {{-- <x-application-mark class="block h-9 w-auto" /> --}}
                        <h3 style="--color-600: var(--primary-600)" class="text-[26px] tracking-tight text-custom-600">Knuckleball</h3>
                    </a>
                </div>

                <!-- Navigation Links -->
                <div class="flex">
                    <div class="hidden space-x-8 sm:-my-px sm:ms-10 sm:flex">
                        <x-nav-link href="{{ route('users.feed') }}" :active="request()->routeIs('users.feed')">
                            {{ __('Feed') }}
                        </x-nav-link>
                        <x-nav-link href="{{ route('players.index') }}" :active="request()->routeIs('players.index')">
                            {{ __('Players') }}
                        </x-nav-link>
                        <x-nav-link href="{{ route('teams.index') }}" :active="request()->routeIs('teams.index')">
                            {{ __('Teams') }}
                        </x-nav-link>
                        <x-nav-link href="{{ route('categories.index') }}" :active="request()->routeIs('categories.index')">
                            {{ __('Categories') }}
                        </x-nav-link>
                        <x-nav-link href="{{ route('events.index') }}" :active="request()->routeIs('events.*')">
                            {{ __('Events') }}
                        </x-nav-link>
                        <x-nav-link href="{{ route('shops.index') }}" :active="request()->routeIs('shops.*')">
                            {{ __('Shops') }}
                        </x-nav-link>
                        @if (auth()->user()?->isSuperAdmin() || auth()->user()?->isEditor())
                            <x-nav-link href="{{ route('filament.cp.pages.dashboard') }}" :active="request()->routeIs('filament.cp.pages.dashboard')">
                                {{ __('Admin Panel') }}
                            </x-nav-link>
                        @endif
                    </div>

                <div class="hidden sm:flex sm:items-center sm:ms-6">
                    <!-- Teams Dropdown -->
                    @if (Laravel\Jetstream\Jetstream::hasTeamFeatures())
                        <div class="ms-3 relative">
                            <x-dropdown align="right" width="60">
                                <x-slot name="trigger">
                                    <span class="inline-flex rounded-md">
                                        <button type="button" class="inline-flex items-center px-3 py-2 border border-transparent text-sm leading-4 font-medium rounded-md text-gray-500 bg-white hover:text-gray-700 focus:outline-hidden focus:bg-gray-50 active:bg-gray-50 transition ease-in-out duration-150">
                                            {{ Auth::user()?->currentTeam->name }}

                                            <svg class="ms-2 -me-0.5 h-4 w-4" xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke-width="1.5" stroke="currentColor">
                                                <path stroke-linecap="round" stroke-linejoin="round" d="M8.25 15L12 18.75 15.75 15m-7.5-6L12 5.25 15.75 9" />
                                            </svg>
                                        </button>
                                    </span>
                                </x-slot>

                                <x-slot name="content">
                                    <div class="w-60">
                                        <!-- Team Management -->
                                        <div class="block px-4 py-2 text-xs text-gray-400">
                                            {{ __('Manage Team') }}
                                        </div>

                                        <!-- Team Settings -->
                                        <x-dropdown-link href="{{ route('teams.show', Auth::user()->currentTeam->id) }}">
                                            {{ __('Team Settings') }}
                                        </x-dropdown-link>

                                        @can('create', Laravel\Jetstream\Jetstream::newTeamModel())
                                            <x-dropdown-link href="{{ route('teams.create') }}">
                                                {{ __('Create New Team') }}
                                            </x-dropdown-link>
                                        @endcan

                                        <!-- Team Switcher -->
                                        @if (Auth::user()->allTeams()->count() > 1)
                                            <div class="border-t border-gray-200"></div>

                                            <div class="block px-4 py-2 text-xs text-gray-400">
                                                {{ __('Switch Teams') }}
                                            </div>

                                            @foreach (Auth::user()->allTeams() as $team)
                                                <x-switchable-team :team="$team" />
                                            @endforeach
                                        @endif
                                    </div>
                                </x-slot>
                            </x-dropdown>
                        </div>
                    @endif

                    <!-- Search -->
                    <button
                        type="button"
                        @click="window.dispatchEvent(new CustomEvent('open-search'))"
                        class="flex items-center justify-center size-9 rounded-full border border-gray-200 text-gray-500 hover:bg-gray-50 transition-colors"
                        aria-label="Search"
                    >
                        <x-heroicon-o-magnifying-glass class="size-4" />
                    </button>

                    <!-- Notification Bell -->
                    @auth
                    <div class="ms-3 relative">
                        @livewire('notification-bell')
                    </div>
                    @endauth

                    <!-- Settings Dropdown -->
                    @if (auth()->check())
                    <div class="ms-3 relative">
                        <x-dropdown align="right" width="48">
                            <x-slot name="trigger">
                                @if (Laravel\Jetstream\Jetstream::managesProfilePhotos())
                                    <button class="flex text-sm border-2 border-transparent rounded-full focus:outline-hidden focus:border-gray-300 transition">
                                        <img class="h-8 w-8 rounded-full object-cover" src="{{ Auth::user()->profile_photo_url }}" alt="{{ Auth::user()?->name }}" />
                                    </button>
                                @else
                                    <span class="inline-flex rounded-md">
                                        <button type="button" class="inline-flex items-center px-3 py-2 border border-transparent text-sm leading-4 font-medium rounded-md text-gray-500 bg-white hover:text-gray-700 focus:outline-hidden focus:bg-gray-50 active:bg-gray-50 transition ease-in-out duration-150">
                                            {{ Auth::user()?->name }}

                                            <svg class="ms-2 -me-0.5 h-4 w-4" xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke-width="1.5" stroke="currentColor">
                                                <path stroke-linecap="round" stroke-linejoin="round" d="M19.5 8.25l-7.5 7.5-7.5-7.5" />
                                            </svg>
                                        </button>
                                    </span>
                                @endif
                            </x-slot>

                            <x-slot name="content">
                                <!-- Account Management -->
                                <div class="block px-4 py-2 text-xs text-gray-400">
                                    {{ __('Manage Account') }}
                                </div>

                                <x-dropdown-link href="{{ route('users.profile', Auth::user()) }}">
                                    {{ __('Profile') }}
                                </x-dropdown-link>

                                <x-dropdown-link href="{{ route('users.profile', ['user' => Auth::user(), 'tab' => 'returns']) }}">
                                    {{ __('My Returns') }}
                                </x-dropdown-link>

                                <x-dropdown-link href="{{ route('requests.index') }}">
                                    {{ __('My Requests') }}
                                </x-dropdown-link>

                                <x-dropdown-link href="{{ route('profile.show') }}">
                                    {{ __('Settings') }}
                                </x-dropdown-link>

                                <x-dropdown-link href="{{ route('messages.index') }}">
                                    {{ __('Messages') }}
                                    @if ($unreadMessages = Auth::user()->unreadConversationsCount())
                                        <span class="ml-1 inline-flex min-w-5 h-5 px-1.5 rounded-full bg-[#D93C3F] text-white text-xs font-bold items-center justify-center">{{ $unreadMessages }}</span>
                                    @endif
                                </x-dropdown-link>

                                <x-dropdown-link href="{{ route('print.index') }}">
                                    {{ __('Print Envelopes') }}
                                    @unless (Auth::user()->isPro())
                                        <span class="ml-1 text-[10px] font-black uppercase tracking-widest text-white bg-[#D93C3F] rounded-full px-1.5 py-0.5">Pro</span>
                                    @endunless
                                </x-dropdown-link>

                                <x-dropdown-link href="{{ route('billing.index') }}">
                                    {{ __('Billing & Listings') }}
                                </x-dropdown-link>

                                @if (Laravel\Jetstream\Jetstream::hasApiFeatures())
                                    <x-dropdown-link href="{{ route('api-tokens.index') }}">
                                        {{ __('API Tokens') }}
                                    </x-dropdown-link>
                                @endif

                                <div class="border-t border-gray-200"></div>

                                <!-- Authentication -->
                                <form method="POST" action="{{ route('logout') }}" x-data>
                                    @csrf

                                    <x-dropdown-link href="{{ route('logout') }}"
                                             @click.prevent="$root.submit();">
                                        {{ __('Log Out') }}
                                    </x-dropdown-link>
                                </form>
                            </x-slot>
                        </x-dropdown>
                    </div>
                    @else
                    <div>
                        <a href="{{ route('login') }}" class="font-bold">{{ __('Login') }}</a>
                    </div>
                    @endif
                </div>
            </div>

            <!-- Hamburger -->
            <div class="-me-2 flex items-center sm:hidden">
                <button @click="open = ! open" class="inline-flex items-center justify-center p-2 rounded-md text-gray-400 hover:text-gray-500 hover:bg-gray-100 focus:outline-hidden focus:bg-gray-100 focus:text-gray-500 transition duration-150 ease-in-out">
                    <svg class="h-6 w-6" stroke="currentColor" fill="none" viewBox="0 0 24 24">
                        <path :class="{'hidden': open, 'inline-flex': ! open }" class="inline-flex" stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M4 6h16M4 12h16M4 18h16" />
                        <path :class="{'hidden': ! open, 'inline-flex': open }" class="hidden" stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 18L18 6M6 6l12 12" />
                    </svg>
                </button>
            </div>
        </div>
    </div>

    <!-- Responsive Navigation Menu -->
    <div :class="{'block': open, 'hidden': ! open}" class="hidden sm:hidden">
        <div class="px-4 pt-3">
            <button
                type="button"
                @click="open = false; window.dispatchEvent(new CustomEvent('open-search'))"
                class="flex items-center gap-2 w-full px-3 py-2 text-sm text-gray-500 border border-gray-200 rounded-full"
            >
                <x-heroicon-o-magnifying-glass class="size-4" />
                {{ __('Search players, teams...') }}
            </button>
        </div>
        <div class="pt-2 pb-3 space-y-1">
            <x-responsive-nav-link href="{{ route('users.feed') }}" :active="request()->routeIs('users.feed')">
                {{ __('Feed') }}
            </x-responsive-nav-link>
            <x-responsive-nav-link href="{{ route('players.index') }}" :active="request()->routeIs('players.index')">
                {{ __('Players') }}
            </x-responsive-nav-link>
            <x-responsive-nav-link href="{{ route('teams.index') }}" :active="request()->routeIs('teams.index')">
                {{ __('Teams') }}
            </x-responsive-nav-link>
            <x-responsive-nav-link href="{{ route('categories.index') }}" :active="request()->routeIs('categories.index')">
                {{ __('Categories') }}
            </x-responsive-nav-link>
            <x-responsive-nav-link href="{{ route('events.index') }}" :active="request()->routeIs('events.*')">
                {{ __('Events') }}
            </x-responsive-nav-link>
            <x-responsive-nav-link href="{{ route('shops.index') }}" :active="request()->routeIs('shops.*')">
                {{ __('Shops') }}
            </x-responsive-nav-link>
            @if (auth()->user()?->isSuperAdmin())
                <x-responsive-nav-link href="{{ route('filament.cp.pages.dashboard') }}" :active="request()->routeIs('filament.cp.pages.dashboard')">
                    {{ __('Admin Panel') }}
                </x-responsive-nav-link>
            @endif
        </div>

        <!-- Responsive Settings Options -->
        <div class="pt-4 pb-1 border-t border-gray-200">
            <div class="flex items-center px-4">
                @auth
                @if (Laravel\Jetstream\Jetstream::managesProfilePhotos())
                    <div class="shrink-0 me-3">
                        <img class="h-10 w-10 rounded-full object-cover" src="{{ Auth::user()?->profile_photo_url }}" alt="{{ Auth::user()?->name }}" />
                    </div>
                @endif

                <div>
                    <div class="font-medium text-base text-gray-800">{{ Auth::user()?->name }}</div>
                    <div class="font-medium text-sm text-gray-500">{{ Auth::user()?->email }}</div>
                </div>
                @endauth
            </div>

            @auth
                <div class="mt-3 space-y-1">
                    <!-- Account Management -->
                    <x-responsive-nav-link href="{{ route('users.profile', Auth::user()) }}" :active="request()->routeIs('users.profile')">
                        {{ __('Profile') }}
                    </x-responsive-nav-link>

                    <x-responsive-nav-link href="{{ route('profile.show') }}" :active="request()->routeIs('profile.show')">
                        {{ __('Settings') }}
                    </x-responsive-nav-link>

                    <x-responsive-nav-link href="{{ route('users.profile', ['user' => Auth::user(), 'tab' => 'returns']) }}">
                        {{ __('My Returns') }}
                    </x-responsive-nav-link>

                    <x-responsive-nav-link href="{{ route('requests.index') }}" :active="request()->routeIs('requests.*')">
                        {{ __('My Requests') }}
                    </x-responsive-nav-link>

                    <x-responsive-nav-link href="{{ route('messages.index') }}" :active="request()->routeIs('messages.*')">
                        {{ __('Messages') }}
                    </x-responsive-nav-link>

                    <x-responsive-nav-link href="{{ route('billing.index') }}" :active="request()->routeIs('billing.index')">
                        {{ __('Billing & Listings') }}
                    </x-responsive-nav-link>

                    @if (Laravel\Jetstream\Jetstream::hasApiFeatures())
                        <x-responsive-nav-link href="{{ route('api-tokens.index') }}" :active="request()->routeIs('api-tokens.index')">
                            {{ __('API Tokens') }}
                        </x-responsive-nav-link>
                    @endif

                    <!-- Authentication -->
                    <form method="POST" action="{{ route('logout') }}" x-data>
                        @csrf

                        <x-responsive-nav-link href="{{ route('logout') }}"
                                       @click.prevent="$root.submit();">
                            {{ __('Log Out') }}
                        </x-responsive-nav-link>
                    </form>

                    <!-- Team Management -->
                    @if (Laravel\Jetstream\Jetstream::hasTeamFeatures())
                        <div class="border-t border-gray-200"></div>

                        <div class="block px-4 py-2 text-xs text-gray-400">
                            {{ __('Manage Team') }}
                        </div>

                        <!-- Team Settings -->
                        <x-responsive-nav-link href="{{ route('teams.show', Auth::user()->currentTeam->id) }}" :active="request()->routeIs('teams.show')">
                            {{ __('Team Settings') }}
                        </x-responsive-nav-link>

                        @can('create', Laravel\Jetstream\Jetstream::newTeamModel())
                            <x-responsive-nav-link href="{{ route('teams.create') }}" :active="request()->routeIs('teams.create')">
                                {{ __('Create New Team') }}
                            </x-responsive-nav-link>
                        @endcan

                        <!-- Team Switcher -->
                        @if (Auth::user()->allTeams()->count() > 1)
                            <div class="border-t border-gray-200"></div>

                            <div class="block px-4 py-2 text-xs text-gray-400">
                                {{ __('Switch Teams') }}
                            </div>

                            @foreach (Auth::user()->allTeams() as $team)
                                <x-switchable-team :team="$team" component="responsive-nav-link" />
                            @endforeach
                        @endif
                    @endif
                </div>
            @else
                <div>
                    <x-responsive-nav-link href="{{ route('login') }}">
                        {{ __('Login') }}
                    </x-responsive-nav-link>
                </div>
            @endauth
        </div>
    </div>

    @livewire('global-search')
</nav>
