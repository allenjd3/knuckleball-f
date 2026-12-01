<?php

namespace App\Enums;

enum InformationRequestType: string
{
    case Address = 'address';
    case Player = 'player';

    public function label(): string
    {
        return match ($this) {
            self::Address => 'Address',
            self::Player => 'Missing player',
        };
    }
}
