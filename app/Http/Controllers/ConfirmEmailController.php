<?php

namespace App\Http\Controllers;

use App\Models\User;
use Illuminate\Auth\Events\Verified;
use Illuminate\Http\RedirectResponse;

class ConfirmEmailController extends Controller
{
    /**
     * Works without signing in, so members who joined in the app can confirm
     * from any browser. The signed link proves they own the inbox.
     */
    public function __invoke(User $user, string $hash): RedirectResponse
    {
        abort_unless(hash_equals(sha1($user->getEmailForVerification()), $hash), 403);

        if (! $user->hasVerifiedEmail() && $user->markEmailAsVerified()) {
            event(new Verified($user));
        }

        session()->flash('flash.banner', 'Your email is confirmed. Welcome to Knuckleball!');

        return redirect()->route('home');
    }
}
