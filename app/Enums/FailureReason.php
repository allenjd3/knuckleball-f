<?php

namespace App\Enums;

use Filament\Support\Contracts\HasLabel;

enum FailureReason: string implements HasLabel
{
    case ReturnToSender = 'return_to_sender';
    case ReturnedUnsigned = 'returned_unsigned';
    case Declined = 'declined';
    case NotAuthentic = 'not_authentic';
    case NeverReturned = 'never_returned';
    case Other = 'other';

    public function getLabel(): string
    {
        return match ($this) {
            self::ReturnToSender => 'Return to sender (RTS)',
            self::ReturnedUnsigned => 'Returned unsigned',
            self::Declined => 'Declined to sign',
            self::NotAuthentic => 'Secretarial / autopen',
            self::NeverReturned => 'Never came back',
            self::Other => 'Other',
        };
    }
}
