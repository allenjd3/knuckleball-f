<?php

namespace App\Enums;

use Filament\Support\Contracts\HasLabel;

enum AddressType: string implements HasLabel
{
    case Mail = 'mail';
    case Email = 'email';

    public function getLabel(): string
    {
        return match ($this) {
            self::Mail => 'Mailing address',
            self::Email => 'Email requests',
        };
    }
}
