<?php

namespace App\Enums;

enum MessagePrivacy: string
{
    case Everyone = 'everyone';
    case Following = 'following';
    case NoOne = 'no_one';

    /**
     * @return array<string, string>
     */
    public static function options(): array
    {
        return collect(self::cases())->mapWithKeys(fn (self $case) => [$case->value => $case->label()])->all();
    }

    public function label(): string
    {
        return match ($this) {
            self::Everyone => 'Everyone',
            self::Following => 'Members I follow',
            self::NoOne => 'No one',
        };
    }
}
