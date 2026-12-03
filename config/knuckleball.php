<?php

return [

    /*
    |--------------------------------------------------------------------------
    | Knuckleball Pro
    |--------------------------------------------------------------------------
    */

    'pro' => [
        'free_scan_limit' => (int) env('KNUCKLEBALL_FREE_SCAN_LIMIT', 50),
        'monthly_price' => 4.99,
        'yearly_price' => 39.99,
        'stripe_price_ids' => array_values(array_filter([
            env('STRIPE_PRO_MONTHLY_PRICE_ID'),
            env('STRIPE_PRO_YEARLY_PRICE_ID'),
            ...explode(',', (string) env('KNUCKLEBALL_PRO_STRIPE_PRICE_IDS', '')),
        ])),
        'revenuecat_entitlement' => env('REVENUECAT_PRO_ENTITLEMENT', 'pro'),
    ],

    /*
    |--------------------------------------------------------------------------
    | Mobile App
    |--------------------------------------------------------------------------
    |
    | Until the app is released this stays empty and the homepage shows a
    | "coming soon" label instead of a link.
    |
    */

    'app_store_url' => env('KNUCKLEBALL_APP_STORE_URL'),

    /*
    |--------------------------------------------------------------------------
    | Card Images
    |--------------------------------------------------------------------------
    */

    'card_images' => [
        'disk' => env('KNUCKLEBALL_CARD_IMAGE_DISK', env('FILESYSTEM_DISK', 'local')),
        'directory' => 'user-cards',
    ],

    /*
    |--------------------------------------------------------------------------
    | Card Intelligence Drivers
    |--------------------------------------------------------------------------
    |
    | Recognition drivers are tried in order until one returns a match.
    |
    */

    'card_intelligence' => [
        'recognition_drivers' => array_filter(explode(',', (string) env('CARD_RECOGNITION_DRIVERS', 'cardsight'))),
        'pricing_driver' => env('CARD_PRICING_DRIVER', 'sportscardspro'),
        'catalog_price_days' => (int) env('CARD_CATALOG_PRICE_DAYS', 7),
        'catalog_matching' => (bool) env('CARD_CATALOG_MATCHING', true),
    ],

];
