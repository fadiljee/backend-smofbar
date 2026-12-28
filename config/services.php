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

    'news_ingest' => [
        'token' => env('NEWS_INGEST_TOKEN'),
    ],

    'news_ai' => [
        'enabled' => filter_var(env('NEWS_AI_ENABLED', true), FILTER_VALIDATE_BOOLEAN),
        'provider' => env('NEWS_AI_PROVIDER', 'gemini'),
        'api_key' => env('NEWS_AI_API_KEY', env('GEMINI_API_KEY')),
        'model' => env('NEWS_AI_MODEL', 'gemini-2.5-flash-lite'),
        'base_url' => env('NEWS_AI_BASE_URL'),
        'timeout' => (int) env('NEWS_AI_TIMEOUT', 15),
        'batch_size' => (int) env('NEWS_AI_BATCH_SIZE', 20),
    ],

    'youtube' => [
        'api_key' => env('YOUTUBE_API_KEY'),
    ],

];
