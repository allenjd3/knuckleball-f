<?php

return [

    /*
    |--------------------------------------------------------------------------
    | Third Party Services
    |--------------------------------------------------------------------------
    |
    | This file is for storing the credentials for third party services such
    | as Mailgun, Postmark, AWS and more. This file provides the de facto
    | location for this type of information, allowing packages to have
    | a conventional file to locate the various service credentials.
    |
    */

    'postmark' => [
        'token' => env('POSTMARK_TOKEN'),
    ],

    'ses' => [
        'key' => env('AWS_ACCESS_KEY_ID'),
        'secret' => env('AWS_SECRET_ACCESS_KEY'),
        'region' => env('AWS_DEFAULT_REGION', 'us-east-1'),
    ],

    'resend' => [
        'key' => env('RESEND_KEY'),
    ],

    'google' => [
        'client_id' => env('GOOGLE_CLIENT_ID'),
        'client_secret' => env('GOOGLE_CLIENT_SECRET'),
        'redirect' => env('GOOGLE_REDIRECT_URI', '/auth/google/callback'),
    ],

    'apple' => [
        'client_id' => env('APPLE_CLIENT_ID'),
        'client_secret' => '',
        'key_id' => env('APPLE_KEY_ID'),
        'team_id' => env('APPLE_TEAM_ID'),
        'private_key' => str_replace('\\n', "\n", (string) env('APPLE_PRIVATE_KEY')),
        'redirect' => env('APPLE_REDIRECT_URI', '/auth/apple/callback'),
    ],

    'google_maps' => [
        'key' => env('GOOGLE_MAPS_KEY'),
    ],

    'google_places' => [
        'key' => env('GOOGLE_PLACES_API_KEY'),
    ],

    'eventbrite' => [
        'token' => env('EVENTBRITE_PRIVATE_TOKEN'),
    ],

    'slack' => [
        'notifications' => [
            'bot_user_oauth_token' => env('SLACK_BOT_USER_OAUTH_TOKEN'),
            'channel' => env('SLACK_BOT_USER_DEFAULT_CHANNEL'),
        ],
    ],

    'turnstile' => [
        'key' => env('TURNSTILE_SITE_KEY'),
        'secret' => env('TURNSTILE_SECRET_KEY'),
    ],

    'cardsight' => [
        'key' => env('CARDSIGHT_API_KEY'),
        'base_url' => env('CARDSIGHT_BASE_URL', 'https://api.cardsight.ai/v1'),
        'timeout' => (int) env('CARDSIGHT_TIMEOUT', 20),
    ],

    'ximilar' => [
        'token' => env('XIMILAR_API_TOKEN'),
        'base_url' => env('XIMILAR_BASE_URL', 'https://api.ximilar.com/collectibles/v2'),
        'timeout' => (int) env('XIMILAR_TIMEOUT', 20),
    ],

    'sportscardspro' => [
        'token' => env('SPORTSCARDSPRO_API_TOKEN'),
        'base_url' => env('SPORTSCARDSPRO_BASE_URL', 'https://www.sportscardspro.com/api'),
        'timeout' => (int) env('SPORTSCARDSPRO_TIMEOUT', 10),
    ],

    'revenuecat' => [
        'webhook_secret' => env('REVENUECAT_WEBHOOK_SECRET'),
    ],

    'stripe_pro' => [
        'webhook_secret' => env('STRIPE_PRO_WEBHOOK_SECRET', env('STRIPE_WEBHOOK_SECRET')),
    ],

    'expo' => [
        'push_url' => env('EXPO_PUSH_URL', 'https://exp.host/--/api/v2/push/send'),
        'access_token' => env('EXPO_ACCESS_TOKEN'),
    ],
];
