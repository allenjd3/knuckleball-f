<?php

namespace App\Enums;

enum SocialProvider: string
{
    case Google = 'google';
    case Apple = 'apple';

    /**
     * Providers with credentials set up. The rest stay hidden.
     *
     * @return array<int, self>
     */
    public static function enabled(): array
    {
        return array_values(array_filter(self::cases(), fn (self $provider): bool => $provider->isEnabled()));
    }

    public function label(): string
    {
        return match ($this) {
            self::Google => 'Google',
            self::Apple => 'Apple',
        };
    }

    public function isEnabled(): bool
    {
        return match ($this) {
            self::Google => filled(config('services.google.client_id')) && filled(config('services.google.client_secret')),
            self::Apple => filled(config('services.apple.client_id')) && filled(config('services.apple.private_key')),
        };
    }
}
