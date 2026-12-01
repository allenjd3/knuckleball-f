<?php

namespace App\Actions\Fortify;

use App\Models\User;
use App\Rules\SignupEmail;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;
use Laravel\Fortify\Contracts\CreatesNewUsers;
use Laravel\Jetstream\Jetstream;
use RyanChandler\LaravelCloudflareTurnstile\Rules\Turnstile;

class CreateNewUser implements CreatesNewUsers
{
    use PasswordValidationRules;

    public function create(array $input): User
    {
        $validated = Validator::make($input, [
            'name' => ['required', 'string', 'max:255'],
            'email' => ['required', 'string', 'email', 'max:255', 'unique:users', new SignupEmail],
            'password' => $this->passwordRules(),
            'cf-turnstile-response' => ['required', new Turnstile],
            'terms' => Jetstream::hasTermsAndPrivacyPolicyFeature() ? ['accepted', 'required'] : '',
        ])->validate();

        $this->ensureNotTooManySignups();

        return User::create([
            'name' => $validated['name'],
            'email' => $validated['email'],
            'password' => Hash::make($validated['password']),
            'published_at' => now(),
        ]);
    }

    private function ensureNotTooManySignups(): void
    {
        $ip = request()->ip();

        $allowed = RateLimiter::attempt("signup-hour:{$ip}", config('signup.per_hour'), fn () => true, 3600)
            && RateLimiter::attempt("signup-day:{$ip}", config('signup.per_day'), fn () => true, 86400);

        if (! $allowed) {
            throw ValidationException::withMessages(['email' => 'Too many sign-ups from this network. Please try again later.']);
        }
    }
}
