<?php

return [

    'minimum_age' => 13,

    /*
    |--------------------------------------------------------------------------
    | Limits
    |--------------------------------------------------------------------------
    |
    | New accounts get tighter limits. Unanswered is how many messages a member
    | can send before the other member replies.
    |
    */

    'new_account_days' => 7,

    'limits' => [
        'new' => ['conversations_per_day' => 3, 'messages_per_day' => 40],
        'established' => ['conversations_per_day' => 20, 'messages_per_day' => 400],
        'messages_per_minute' => 15,
        'unanswered' => 3,
        'same_message_conversations' => 3,
    ],

    'strikes' => [
        'before_suspension' => 5,
        'window_hours' => 24,
        'suspension_hours' => 24,
    ],

    /*
    |--------------------------------------------------------------------------
    | Links
    |--------------------------------------------------------------------------
    |
    | Every other link is refused.
    |
    */

    'allowed_links' => [
        'knuckleball.app', 'usps.com', 'ups.com', 'fedex.com', 'dhl.com', 'canadapost-postescanada.ca',
    ],

    'image_hosts' => [
        'imgur.com', 'ibb.co', 'imgbb.com', 'postimg.cc', 'postimages.org', 'flickr.com', 'flic.kr', 'photos.app.goo.gl',
        'photos.google.com', 'giphy.com', 'gph.is', 'tenor.com', 'gyazo.com', 'prnt.sc', 'lightshot.com', 'photobucket.com',
        'tinypic.com', 'snipboard.io', 'cloudinary.com', 'pinterest.com', 'pin.it',
    ],

    'other_apps' => 'snap ?chat|whats ?app|telegram|kik|discord|we ?chat|skype|face ?time|instagram|insta|tik ?tok|messenger|signal|zoom',

    /*
    |--------------------------------------------------------------------------
    | Safety And Scam Patterns
    |--------------------------------------------------------------------------
    |
    | Safety matches are also sent to admins straight away.
    |
    */

    'safety_patterns' => [
        'how old (?:are|r) (?:you|u)',
        'what grade (?:are|r) (?:you|u)',
        'what school do (?:you|u)',
        'where do (?:you|u) go to school',
        'are (?:your|ur) parents (?:home|around|there)',
        '(?:are|r) (?:you|u) home alone',
        'do(?:n\'?t| not) tell (?:your|ur) (?:mom|mum|dad|parents|teacher)',
        'our (?:little )?secret',
        'meet (?:me )?alone',
        'come alone',
    ],

    'scam_patterns' => [
        '(?:pay|paid|paying|payment|send|buy|get)\b.{0,30}\b(?:gift cards?|bitcoin|crypto|btc|ethereum|usdt)',
        'western union|moneygram|money gram',
        '(?:cashier\'?s|certified) che(?:ck|que)',
        '(?:send|give|tell|text) me (?:the|your|ur) (?:verification |security |login )?code',
        '(?:your|ur) (?:password|social security|ssn|bank login|pin number)',
    ],

];
