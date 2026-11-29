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
            self::Unsigned => 'bg-slate-100 text-slate-700',
            self::Sent => 'bg-amber-100 text-amber-800',
            self::Signed => 'bg-green-100 text-green-800',
            self::Rts => 'bg-red-100 text-red-700',
        };
    }
}
