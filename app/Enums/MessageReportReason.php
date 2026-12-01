<?php

namespace App\Enums;

enum MessageReportReason: string
{
    case Harassment = 'harassment';
    case Inappropriate = 'inappropriate';
    case Scam = 'scam';
    case Spam = 'spam';
    case Other = 'other';
    case Automatic = 'automatic';

    /**
     * Reasons a member can choose.
     *
     * @return array<string, string>
     */
    public static function options(): array
    {
        return collect(self::cases())->reject(fn (self $case) => $case === self::Automatic)->mapWithKeys(fn (self $case) => [$case->value => $case->label()])->all();
    }

    public function label(): string
    {
        return match ($this) {
            self::Harassment => 'Harassment or bullying',
            self::Inappropriate => 'Inappropriate or not family friendly',
            self::Scam => 'Scam or dishonest deal',
            self::Spam => 'Spam',
            self::Other => 'Something else',
            self::Automatic => 'Flagged automatically',
        };
    }
}
