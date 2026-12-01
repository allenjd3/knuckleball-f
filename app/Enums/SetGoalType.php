<?php

namespace App\Enums;

enum SetGoalType: string
{
    case SignedTtm = 'signed_ttm';
    case BaseCollection = 'base_collection';

    public function label(): string
    {
        return match ($this) {
            self::SignedTtm => 'Signed TTM',
            self::BaseCollection => 'Base Collection',
        };
    }
}
