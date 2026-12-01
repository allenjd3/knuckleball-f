<?php

namespace App\Services;

use App\Enums\SocialProvider;
use App\Exceptions\SocialSignInException;
use App\Models\SocialAccount;
use App\Models\User;
use App\Rules\SignupEmail;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;
use Laravel\Socialite\Contracts\User as ProviderUser;

class SocialSignIn
{
    public function __construct(private LanguageFilter $language) {}

    /**
     * The member this provider account belongs to, creating one if it is new.
     * An existing member with the same email is never linked automatically,
     * because the email alone does not prove the account is theirs.
     */
    public function userFor(SocialProvider $provider, ProviderUser $profile, ?string $ip): User
    {
        $account = $this->account($provider, $profile);

        if ($account) {
            $this->rememberToken($account, $profile);

            return $account->user;
        }

        $email = $this->verifiedEmail($provider, $profile);

        if (User::query()->whereRaw('lower(email) = ?', [$email])->exists()) {
            throw new SocialSignInException("You already have an account with this email. Sign in with your password, then connect {$provider->label()} in Settings.");
        }

        $validator = Validator::make(['email' => $email], ['email' => ['required', 'email', 'max:255', new SignupEmail]]);

        if ($validator->fails()) {
            throw new SocialSignInException($validator->errors()->first());
        }

        $this->ensureNotTooManySignups($ip);

        return DB::transaction(function () use ($provider, $profile, $email): User {
            $user = User::create([
                'name' => $this->displayName($profile),
                'email' => $email,
                'password' => Hash::make(Str::password(40)),
                'published_at' => now(),
            ]);

            $user->forceFill(['email_verified_at' => now()])->save();
            $this->link($user, $provider, $profile);

            return $user;
        });
    }

    public function connect(User $user, SocialProvider $provider, ProviderUser $profile): void
    {
        $account = $this->account($provider, $profile);

        if ($account && $account->user_id !== $user->id) {
            throw new SocialSignInException("That {$provider->label()} account is connected to another member.");
        }

        if ($user->socialAccounts()->where('provider', $provider->value)->where('provider_user_id', '!=', (string) $profile->getId())->exists()) {
            throw new SocialSignInException("Disconnect your current {$provider->label()} account first.");
        }

        $account ? $this->rememberToken($account, $profile) : $this->link($user, $provider, $profile);

        if (! $user->hasVerifiedEmail() && $this->isVerified($provider, $profile) && mb_strtolower($user->email) === mb_strtolower((string) $profile->getEmail())) {
            $user->markEmailAsVerified();
        }
    }

    private function account(SocialProvider $provider, ProviderUser $profile): ?SocialAccount
    {
        if (blank($profile->getId())) {
            throw new SocialSignInException("{$provider->label()} didn't confirm who you are. Please try again.");
        }

        return SocialAccount::query()
            ->with('user')
            ->where('provider', $provider->value)
            ->where('provider_user_id', (string) $profile->getId())
            ->first();
    }

    private function link(User $user, SocialProvider $provider, ProviderUser $profile): void
    {
        $user->socialAccounts()->create([
            'provider' => $provider,
            'provider_user_id' => (string) $profile->getId(),
            'email' => $profile->getEmail(),
            'refresh_token' => $provider === SocialProvider::Apple ? ($profile->refreshToken ?? null) : null,
        ]);
    }

    private function rememberToken(SocialAccount $account, ProviderUser $profile): void
    {
        if ($account->provider === SocialProvider::Apple && filled($profile->refreshToken ?? null)) {
            $account->update(['refresh_token' => $profile->refreshToken]);
        }
    }

    private function verifiedEmail(SocialProvider $provider, ProviderUser $profile): string
    {
        if (blank($profile->getEmail()) || ! $this->isVerified($provider, $profile)) {
            throw new SocialSignInException("{$provider->label()} didn't share a confirmed email. Join with your email instead.");
        }

        return mb_strtolower(trim($profile->getEmail()));
    }

    private function isVerified(SocialProvider $provider, ProviderUser $profile): bool
    {
        $raw = method_exists($profile, 'getRaw') ? (array) $profile->getRaw() : [];

        return filter_var($raw['email_verified'] ?? $raw['verified_email'] ?? false, FILTER_VALIDATE_BOOLEAN);
    }

    private function displayName(ProviderUser $profile): string
    {
        $name = Str::limit(trim((string) $profile->getName()), 80, '');
        $isUsable = $name !== '' && ! (new User)->isReservedName($name) && ! $this->language->isOffensive($name);

        return $isUsable ? $name : 'Collector';
    }

    private function ensureNotTooManySignups(?string $ip): void
    {
        $allowed = RateLimiter::attempt("signup-hour:{$ip}", config('signup.per_hour'), fn () => true, 3600)
            && RateLimiter::attempt("signup-day:{$ip}", config('signup.per_day'), fn () => true, 86400);

        if (! $allowed) {
            throw new SocialSignInException('Too many sign-ups from this network. Please try again later.');
        }
    }
}
