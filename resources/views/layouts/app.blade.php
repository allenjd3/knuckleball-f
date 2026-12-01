<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
    <head>
        <meta charset="utf-8">
        <meta name="viewport" content="width=device-width, initial-scale=1">
        <meta name="csrf-token" content="{{ csrf_token() }}">

        <title>@stack('page-title'){{ config('app.name', 'Knuckleball') }}</title>
        @stack('head')
        <link rel="shortcut icon" href={{ asset('favicon-32x32.png') }} />

        <!-- Fonts -->
        <link rel="preconnect" href="https://use.typekit.net">
        <link rel="preconnect" href="https://fonts.bunny.net">

        <link href="https://use.typekit.net/hfy1qol.css" rel="stylesheet">
        <link href="https://fonts.bunny.net/css?family=inter:400,500,600,700&display=swap" rel="stylesheet" />

        <!-- Google Maps -->
        <script src="https://maps.googleapis.com/maps/api/js?key={{ config('services.google_maps.key') }}&loading=async"></script>
        <script>
            window.knuckleballMapStyle = [
                {"featureType":"all","elementType":"labels.text.fill","stylers":[{"color":"#7c93a3"},{"lightness":"-10"}]},
                {"featureType":"administrative.country","elementType":"geometry","stylers":[{"visibility":"on"}]},
                {"featureType":"administrative.country","elementType":"geometry.stroke","stylers":[{"color":"#a0a4a5"}]},
                {"featureType":"administrative.province","elementType":"geometry.stroke","stylers":[{"color":"#62838e"}]},
                {"featureType":"landscape","elementType":"geometry.fill","stylers":[{"color":"#dde3e3"}]},
                {"featureType":"landscape.man_made","elementType":"geometry.stroke","stylers":[{"color":"#3f4a51"},{"weight":"0.30"}]},
                {"featureType":"poi","elementType":"all","stylers":[{"visibility":"simplified"}]},
                {"featureType":"poi.attraction","elementType":"all","stylers":[{"visibility":"on"}]},
                {"featureType":"poi.business","elementType":"all","stylers":[{"visibility":"off"}]},
                {"featureType":"poi.government","elementType":"all","stylers":[{"visibility":"off"}]},
                {"featureType":"poi.park","elementType":"all","stylers":[{"visibility":"on"}]},
                {"featureType":"poi.park","elementType":"geometry.fill","stylers":[{"color":"#a9de83"}]},
                {"featureType":"poi.park","elementType":"geometry.stroke","stylers":[{"color":"#bae6a1"}]},
                {"featureType":"poi.sports_complex","elementType":"all","stylers":[{"visibility":"on"}]},
                {"featureType":"poi.sports_complex","elementType":"geometry.fill","stylers":[{"color":"#c6e8b3"}]},
                {"featureType":"poi.sports_complex","elementType":"geometry.stroke","stylers":[{"color":"#bae6a1"}]},
                {"featureType":"road","elementType":"all","stylers":[{"saturation":"-100"},{"visibility":"on"}]},
                {"featureType":"road","elementType":"geometry.stroke","stylers":[{"color":"#a9b4b8"}]},
                {"featureType":"road.highway","elementType":"geometry.fill","stylers":[{"color":"#f5f5f5"}]},
                {"featureType":"road.highway","elementType":"geometry.stroke","stylers":[{"color":"#d6d6d6"}]},
                {"featureType":"road.arterial","elementType":"geometry.fill","stylers":[{"color":"#ffffff"}]},
                {"featureType":"road.local","elementType":"geometry.fill","stylers":[{"color":"#ffffff"}]},
                {"featureType":"transit","elementType":"all","stylers":[{"visibility":"off"}]},
                {"featureType":"water","elementType":"geometry.fill","stylers":[{"color":"#a3c7df"}]}
            ];
        </script>

        @filamentStyles
        @vite('resources/css/app.css')
    </head>
    <body class="font-sans antialiased">
        <x-banner />

        <div class="min-h-screen flex flex-col">
            @livewire('navigation-menu')

            @auth
                @unless (auth()->user()->hasVerifiedEmail())
                    <div class="bg-amber-50 border-b border-amber-200">
                        <div class="max-w-7xl mx-auto px-4 sm:px-6 lg:px-8 py-3 flex flex-wrap items-center justify-between gap-3 text-sm text-amber-900">
                            <p>{{ session('status') === 'verification-link-sent' ? 'We sent a new link to ' . auth()->user()->email . '.' : 'Confirm your email to see addresses, post, scan and message. Check your inbox for the link.' }}</p>
                            <form method="POST" action="{{ route('verification.send') }}">
                                @csrf
                                <button type="submit" class="font-semibold underline">Send the link again</button>
                            </form>
                        </div>
                    </div>
                @endunless
            @endauth

            <main class="grow">
                {{ $slot }}
            </main>

            <footer class="bg-[#111827] text-sm text-gray-300">
                <div class="max-w-7xl mx-auto px-4 sm:px-6 lg:px-8 py-14 flex flex-col items-center text-center">
                    <a href="{{ route('home') }}" class="font-display text-3xl text-white">KNUCKLEBALL</a>
                    <nav aria-label="{{ __('Footer') }}" class="mt-8">
                        <ul class="flex flex-wrap justify-center gap-x-7 gap-y-3 font-semibold">
                            <li><a href="{{ route('players.index') }}" class="hover:text-white">TTM Database</a></li>
                            <li><a href="{{ route('teams.index') }}" class="hover:text-white">Teams</a></li>
                            <li><a href="{{ route('categories.index') }}" class="hover:text-white">Categories</a></li>
                            <li><a href="{{ route('sets.browse') }}" class="hover:text-white">Sets</a></li>
                            <li><a href="{{ route('packs.browse') }}" class="hover:text-white">Packs</a></li>
                            <li><a href="{{ route('events.index') }}" class="hover:text-white">Signing Events</a></li>
                            <li><a href="{{ route('shops.index') }}" class="hover:text-white">Card Shops</a></li>
                            <li><a href="{{ route('users.feed') }}" class="hover:text-white">Feed</a></li>
                        </ul>
                    </nav>
                    <p class="mt-10 max-w-lg leading-relaxed">Are you a player or agent? Reach out to us directly for profile verification and ownership requests. We're here to help ensure accurate representation.</p>
                    <a href="mailto:hello@knuckleball.app?subject=Player%20Verification&amp;body=Hi%20Knuckleball" class="mt-7 rounded-full border border-gray-500 px-6 py-2.5 font-semibold text-white hover:border-white transition-colors">Drop Us A Line</a>
                    <div class="mt-8 flex gap-6 font-semibold">
                        <a href="https://www.facebook.com/profile.php?id=61570261658450" class="hover:text-white">Facebook</a>
                        <a href="https://www.instagram.com/knuckleballapp/" class="hover:text-white">Instagram</a>
                    </div>
                    <div class="mt-10 w-full border-t border-gray-700 pt-8 flex flex-wrap justify-center gap-x-8 gap-y-2">
                        <p>Copyright &copy; {{ date('Y') }} Knuckleball | All rights reserved | Made in the USA</p>
                        <a href="{{ route('dmca') }}" class="hover:text-white">DMCA Policy</a>
                    </div>
                </div>
            </footer>
        </div>

        @stack('modals')

        <x-lightbox />

        @livewire('notifications')

        @filamentScripts
        @vite('resources/js/app.js')

        @stack('scripts')
        <script async src="https://www.googletagmanager.com/gtag/js?id=G-899C14WKNP"></script>
        <script>
            window.dataLayer = window.dataLayer || [];
            function gtag(){dataLayer.push(arguments);}
            gtag('js', new Date());

            gtag('config', 'G-899C14WKNP');
        </script>
    </body>
</html>
