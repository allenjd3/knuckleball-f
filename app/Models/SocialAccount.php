<?php

namespace App\Models;

use App\Enums\SocialProvider;
use App\Jobs\RevokeAppleToken;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class SocialAccount extends Model
{
    protected $guarded = [];

    protected $hidden = ['refresh_token'];

    protected static function booted(): void
    {
        static::deleted(function (SocialAccount $account): void {
            if ($account->provider === SocialProvider::Apple && filled($account->refresh_token)) {
                RevokeAppleToken::dispatch($account->refresh_token);
            }
        });
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    protected function casts(): array
    {
        return [
            'provider' => SocialProvider::class,
            'refresh_token' => 'encrypted',
        ];
    }
}
