<?php

namespace App\Enums;

enum MessageViolation: string
{
    case Image = 'image';
    case Language = 'language';
    case Link = 'link';
    case ContactInfo = 'contact_info';
    case Safety = 'safety';
    case Scam = 'scam';
    case Duplicate = 'duplicate';

    public function label(): string
    {
        return match ($this) {
            self::Image => 'Image',
            self::Language => 'Offensive language',
            self::Link => 'Outside link',
            self::ContactInfo => 'Contact information',
            self::Safety => 'Safety concern',
            self::Scam => 'Possible scam',
            self::Duplicate => 'Mass message',
        };
    }

    public function message(): string
    {
        return match ($this) {
            self::Image => "Images can't be shared in messages. Remove the image or link and try again.",
            self::Language => 'Knuckleball is family friendly. Please reword that and try again.',
            self::Link => "Outside links can't be shared in messages, except shipping carriers.",
            self::ContactInfo => "To keep everyone safe, phone numbers, emails and other apps can't be shared in messages.",
            self::Safety => "That message isn't allowed on Knuckleball.",
            self::Scam => "That looks like something scammers ask for, so it can't be sent.",
            self::Duplicate => "You've already sent that message to several members.",
        };
    }
}
