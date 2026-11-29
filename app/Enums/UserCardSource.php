<?php

namespace App\Enums;

enum UserCardSource: string
{
    case Scanned = 'scanned';
    case Manual = 'manual';
}
