<?php

namespace App\Enums;

use Filament\Support\Contracts\HasColor;
use Filament\Support\Contracts\HasLabel;

enum SendMethod: string implements HasColor, HasLabel
{
    case Mail = 'mail';
    case Email = 'email';

    public function getLabel(): string
    {
        return match ($this) {
            self::Mail => 'By mail',
            self::Email => 'By email request',
        };
    }

    public function getColor(): string
    {
        return match ($this) {
            self::Mail => 'gray',
            self::Email => 'info',
        };
    }

    /**
     * How the feed describes the send, e.g. "Jane sent mail to Player".
     */
    public function feedVerb(): string
    {
        return match ($this) {
            self::Mail => 'sent mail to',
            self::Email => 'sent an email request to',
        };
    }
}
