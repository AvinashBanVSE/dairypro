<?php

declare(strict_types=1);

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

    'resend' => [
        'key' => env('RESEND_KEY'),
    ],

    'ses' => [
        'key' => env('AWS_ACCESS_KEY_ID'),
        'secret' => env('AWS_SECRET_ACCESS_KEY'),
        'region' => env('AWS_DEFAULT_REGION', 'us-east-1'),
    ],

    'slack' => [
        'notifications' => [
            'bot_user_oauth_token' => env('SLACK_BOT_USER_OAUTH_TOKEN'),
            'channel' => env('SLACK_BOT_USER_DEFAULT_CHANNEL'),
        ],
    ],

    /*
    |--------------------------------------------------------------------------
    | Ola Maps Configuration
    |--------------------------------------------------------------------------
    |
    | Configuration for Ola Maps API integration
    | Used for route optimization, geocoding, and navigation services
    | Sign up at: https://maps.olakrutrim.com/
    |
    */
    'ola_maps' => [
        'api_key' => env('OLA_MAPS_API_KEY'),
        'base_url' => env('OLA_MAPS_BASE_URL', 'https://api.olamaps.io/routing/v1'),
        'timeout' => env('OLA_MAPS_TIMEOUT', 30), // Request timeout in seconds
        'cache_minutes' => env('OLA_MAPS_CACHE_MINUTES', 60), // Cache duration in minutes
        'enable_cache' => env('OLA_MAPS_ENABLE_CACHE', true),
    ],

];
