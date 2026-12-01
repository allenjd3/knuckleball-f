<?php

return [

    'per_hour' => 5,

    'per_day' => 15,

    /*
    |--------------------------------------------------------------------------
    | Throwaway Email Providers
    |--------------------------------------------------------------------------
    */

    'disposable_domains' => [
        '10minutemail.com', '10minutemail.net', '20minutemail.com', '33mail.com', 'anonbox.net', 'burnermail.io', 'byom.de',
        'deadaddress.com', 'discard.email', 'discardmail.com', 'dispostable.com', 'dropmail.me', 'emailondeck.com',
        'emailfake.com', 'fakeinbox.com', 'fakemail.net', 'getairmail.com', 'getnada.com', 'grr.la', 'guerrillamail.biz',
        'guerrillamail.com', 'guerrillamail.de', 'guerrillamail.info', 'guerrillamail.net', 'guerrillamail.org',
        'guerrillamailblock.com', 'inboxkitten.com', 'incognitomail.org', 'jetable.org', 'mail-temp.com', 'mail.tm',
        'mailcatch.com', 'maildrop.cc', 'mailinator.com', 'mailinator.net', 'mailnesia.com', 'mailnull.com', 'mailsac.com',
        'minuteinbox.com', 'mintemail.com', 'moakt.com', 'mohmal.com', 'mytemp.email', 'nada.email', 'sharklasers.com',
        'spam4.me', 'spambog.com', 'spamgourmet.com', 'temp-mail.io', 'temp-mail.org', 'tempail.com', 'tempinbox.com',
        'tempmail.com', 'tempmail.net', 'tempmailo.com', 'tempr.email', 'throwawaymail.com', 'trash-mail.com',
        'trashmail.com', 'trashmail.de', 'trbvm.com', 'yopmail.com', 'yopmail.fr', 'yopmail.net',
    ],

    /*
    |--------------------------------------------------------------------------
    | Reserved Names
    |--------------------------------------------------------------------------
    |
    | Keeps members from posing as the Knuckleball team. Admins and editors are
    | exempt.
    |
    */

    'reserved_anywhere' => ['knuckleball'],

    'reserved_words' => ['admin', 'administrator', 'moderator'],

    'reserved_names' => ['support', 'staff', 'official', 'help', 'helpdesk', 'team', 'customer service', 'customer support'],

];
