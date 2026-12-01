<?php

namespace App\Jobs;

use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldBeEncrypted;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Laravel\Socialite\Facades\Socialite;

/**
 * Apple asks apps to revoke access when a member deletes their account.
 */
class RevokeAppleToken implements ShouldBeEncrypted, ShouldQueue
{
    use Dispatchable;
    use InteractsWithQueue;
    use Queueable;

    public int $tries = 3;

    public int $backoff = 60;

    public function __construct(public string $refreshToken) {}

    public function handle(): void
    {
        Socialite::driver('apple')->stateless()->revokeToken($this->refreshToken, 'refresh_token');
    }
}
