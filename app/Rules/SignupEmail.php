<?php

namespace App\Rules;

use App\Models\User;
use App\Support\CanonicalEmail;
use Closure;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Support\Facades\DB;

class SignupEmail implements ValidationRule
{
    public function __construct(private ?int $ignoreUserId = null) {}

    public function validate(string $attribute, mixed $value, Closure $fail): void
    {
        $email = CanonicalEmail::from((string) $value);
        $domain = str($email)->after('@')->toString();

        $isDisposable = collect(config('signup.disposable_domains'))
            ->contains(fn (string $disposable): bool => $domain === $disposable || str_ends_with($domain, ".{$disposable}"));

        if ($isDisposable) {
            $fail('Use a permanent email address. Temporary inboxes are not allowed.');

            return;
        }

        if (DB::table('blocked_emails')->where('email_hash', CanonicalEmail::hash($email))->exists()) {
            $fail("This email can't be used to create an account.");

            return;
        }

        $isTaken = User::query()
            ->where('canonical_email', $email)
            ->when($this->ignoreUserId, fn ($query) => $query->whereKeyNot($this->ignoreUserId))
            ->exists();

        if ($isTaken) {
            $fail('That email already has a Knuckleball account. Try signing in instead.');
        }
    }
}
