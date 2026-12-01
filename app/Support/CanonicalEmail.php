<?php

namespace App\Support;

/**
 * One address per inbox: "J.Doe+cards@googlemail.com" and "jdoe@gmail.com"
 * are the same person.
 */
class CanonicalEmail
{
    private const PLUS_ADDRESSING = ['gmail.com', 'outlook.com', 'hotmail.com', 'live.com', 'icloud.com', 'me.com', 'fastmail.com', 'proton.me', 'protonmail.com'];

    public static function from(string $email): string
    {
        $email = mb_strtolower(trim($email));
        [$local, $domain] = array_pad(explode('@', $email, 2), 2, '');
        $domain = $domain === 'googlemail.com' ? 'gmail.com' : $domain;

        if (in_array($domain, self::PLUS_ADDRESSING, true)) {
            $local = explode('+', $local, 2)[0];
        }

        if ($domain === 'gmail.com') {
            $local = str_replace('.', '', $local);
        }

        return "{$local}@{$domain}";
    }

    public static function hash(string $email): string
    {
        return hash_hmac('sha256', self::from($email), (string) config('app.key'));
    }
}
