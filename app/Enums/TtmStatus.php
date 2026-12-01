<?php

namespace App\Enums;

enum TtmStatus: string
{
    case Unsigned = 'unsigned';
    case Sent = 'sent';
    case Signed = 'signed';
    case Rts = 'rts';

    public function label(): string
    {
        return match ($this) {
            self::Unsigned => 'Unsigned',
            self::Sent => 'In the Mail',
            self::Signed => 'Autographed',
            self::Rts => 'Return to Sender',
        };
    }

    /**
     * Tailwind classes for the status pill.
     */
    public function badgeClasses(): string
    {
        return match ($this) {
            self::Unsigned => 'bg-gray-50 text-gray-600 border border-gray-200',
            self::Sent => 'bg-amber-50 text-amber-700 border border-amber-200',
            self::Signed => 'bg-green-50 text-green-700 border border-green-200',
            self::Rts => 'bg-red-50 text-red-600 border border-red-200',
        };
    }
}
