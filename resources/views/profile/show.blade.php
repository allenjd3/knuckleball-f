<x-app-layout>
    <x-slot name="header">
        <h2 class="font-semibold text-xl text-gray-800 leading-tight">
            {{ __('Profile') }}
        </h2>
    </x-slot>

    <div>
        <div class="max-w-7xl mx-auto py-10 sm:px-6 lg:px-8">
            @if (Laravel\Fortify\Features::canUpdateProfileInformation())
                @livewire('profile.update-profile-information-form')

                <x-section-border />
            @endif

            @if (Laravel\Fortify\Features::enabled(Laravel\Fortify\Features::updatePasswords()))
                <div class="mt-10 sm:mt-0">
                    @livewire('profile.update-password-form')
                </div>

                <x-section-border />
            @endif

            @if (Laravel\Fortify\Features::canManageTwoFactorAuthentication())
                <div class="mt-10 sm:mt-0">
                    @livewire('profile.two-factor-authentication-form')
                </div>

                <x-section-border />
            @endif

            @if (\App\Enums\SocialProvider::enabled())
                <div class="mt-10 sm:mt-0 px-4 sm:px-0">
                    <h3 class="font-sans text-lg font-medium tracking-normal text-gray-900">{{ __('Connected accounts') }}</h3>
                    <p class="mt-1 text-sm text-gray-600">{{ __('Sign in without a password. To set or change your password, use Forgot password on the sign-in page.') }}</p>
                    <ul class="mt-4 max-w-xl divide-y divide-gray-200 rounded-lg border border-gray-200 bg-white">
                        @foreach (\App\Enums\SocialProvider::enabled() as $provider)
                            @php $account = auth()->user()->socialAccounts->firstWhere('provider', $provider); @endphp
                            <li class="flex items-center justify-between gap-4 p-4 text-sm">
                                <span class="min-w-0"><span class="block font-semibold text-gray-900">{{ $provider->label() }}</span><span class="block truncate text-gray-500">{{ $account ? ($account->email ?? __('Connected')) : __('Not connected') }}</span></span>
                                @if ($account)
                                    <form method="POST" action="{{ route('social.disconnect', $provider) }}">
                                        @csrf
                                        @method('DELETE')
                                        <button type="submit" class="font-semibold text-gray-700 underline">{{ __('Disconnect') }}</button>
                                    </form>
                                @else
                                    <a href="{{ route('social.connect', $provider) }}" class="font-semibold text-[#B23F3A] underline">{{ __('Connect') }}</a>
                                @endif
                            </li>
                        @endforeach
                    </ul>
                </div>

                <x-section-border />
            @endif

            <div class="mt-10 sm:mt-0">
                @livewire('profile.logout-other-browser-sessions-form')
            </div>

            @if (Laravel\Jetstream\Jetstream::hasAccountDeletionFeatures())
                <x-section-border />

                <div class="mt-10 sm:mt-0">
                    @livewire('profile.delete-user-form')
                </div>
            @endif
        </div>
    </div>
</x-app-layout>
