<?php

return [
    /*
    |--------------------------------------------------------------------------
    | Third Party Services
    |--------------------------------------------------------------------------
    |
    | This file is for storing the credentials for third party services such
    | as Resend, Postmark, AWS, and more. This file provides the de facto
    | location for this type of information, allowing packages to have
    | a conventional file to locate the various service credentials.
    |
    */

    'postmark' => [
        'key' => env('POSTMARK_API_KEY'),
    ],

    'resend' => [
        'key' => env('RESEND_API_KEY'),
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
    'telegram' => [
        'bot_token' => env('TELEGRAM_BOT_TOKEN'),
        'chat_id' => env('TELEGRAM_CHAT_ID'),
        'installation_chat_id' => env('TELEGRAM_INSTALLATION_CHAT_ID'),
        'other_chat_id' => env('TELEGRAM_OTHER_CHAT_ID'),
    ],

    'billing' => [
        'base_url' => env('BILLING_SERVER_URL', 'https://billing-server.test'),
        'api_token' => env('BILLING_SERVER_API_TOKEN'),
        'amount_lookup_endpoint' => env('BILLING_SERVER_AMOUNT_LOOKUP_ENDPOINT', '/bill-details'),
        'extend_plan_endpoint' => env('BILLING_SERVER_EXTEND_PLAN_ENDPOINT', '/extend-plan'),
        'payment_status_endpoint' => env('BILLING_SERVER_PAYMENT_STATUS_ENDPOINT', '/payment-status'),
    ],

    'broadband' => [
        'url' => env('BROADBAND_API_URL'),
    ],

    'cg_api' => [
        'url' => env('CG_API_URL'),
        'client_id' => env('CG_API_CLIENT_ID'),
        'client_secret' => env('CG_API_CLIENT_SECRET'),
        'timeout' => (int) env('CG_API_TIMEOUT', 30),
        'connect_timeout' => (int) env('CG_API_CONNECT_TIMEOUT', 15),
        'processing_grace_seconds' => (int) env('CG_API_PROCESSING_GRACE_SECONDS', 60),
        'processing_retry_seconds' => (int) env('CG_API_PROCESSING_RETRY_SECONDS', 60),
        'processing_max_age_seconds' => (int) env('CG_API_PROCESSING_MAX_AGE_SECONDS', 600),
    ],

    'package_activation' => [
        'driver' => env('PACKAGE_ACTIVATION_DRIVER', 'unconfigured'),
    ],

    'nominatim' => [
        'base_url' => env('NOMINATIM_BASE_URL', 'https://nominatim.openstreetmap.org'),
        'user_agent' => env(
            'NOMINATIM_USER_AGENT',
            'CG-NET-Backend/1.0 (installation reverse geocode; https://chenguangnetwork.io)',
        ),
        'timeout' => (int) env('NOMINATIM_TIMEOUT', 8),
        'connect_timeout' => (int) env('NOMINATIM_CONNECT_TIMEOUT', 5),
        'cache_ttl' => (int) env('NOMINATIM_CACHE_TTL', 2592000),
        'min_interval_ms' => (int) env('NOMINATIM_MIN_INTERVAL_MS', 1000),
    ],

    'overpass' => [
        'base_url' => env('OVERPASS_BASE_URL', 'https://overpass-api.de/api/interpreter'),
    ],
];
