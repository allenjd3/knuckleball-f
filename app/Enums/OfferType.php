<?php

namespace App\Enums;

enum OfferType: string
{
    case Cash = 'cash';
    case Trade = 'trade';

    public function label(): string
    {
        return match ($this) {
            self::Cash => 'Cash offer',
            self::Trade => 'Trade offer',
        };
    }
}
