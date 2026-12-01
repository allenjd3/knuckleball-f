<?php

namespace App\Enums;

enum InformationRequestStatus: string
{
    case Open = 'open';
    case Fulfilled = 'fulfilled';
    case Declined = 'declined';

    public function label(): string
    {
        return match ($this) {
            self::Open => 'Open',
            self::Fulfilled => 'Added',
            self::Declined => 'Not added',
        };
    }

    public function color(): string
    {
        return match ($this) {
            self::Open => 'warning',
            self::Fulfilled => 'success',
            self::Declined => 'gray',
        };
    }

    public function badgeClasses(): string
    {
        return match ($this) {
            self::Open => 'bg-amber-50 text-amber-700 border border-amber-200',
            self::Fulfilled => 'bg-green-50 text-green-700 border border-green-200',
            self::Declined => 'bg-gray-50 text-gray-600 border border-gray-200',
        };
    }
}
