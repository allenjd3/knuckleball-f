<?php

namespace App\Enums;

enum PackVisibility: string
{
    case Private = 'private';
    case Public = 'public';
    case Collaborative = 'collaborative';

    public function label(): string
    {
        return match ($this) {
            self::Private => 'Private',
            self::Public => 'Public',
            self::Collaborative => 'Collaborative',
        };
    }

    public function isVisibleToOthers(): bool
    {
        return $this !== self::Private;
    }
}
