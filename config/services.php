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

    'gemini' => [
        'key' => env('GEMINI_API_KEY'),
        'model' => env('GEMINI_MODEL', 'gemini-3.5-flash-lite'),
    ],

    'openai' => [
        'key' => env('OPENAI_API_KEY'),
        'model' => env('OPENAI_MODEL', 'gpt-4o-mini'),
    ],

    'google' => [
        'client_id' => env('GOOGLE_CLIENT_ID'),
        'client_secret' => env('GOOGLE_CLIENT_SECRET'),
        'redirect' => env('GOOGLE_REDIRECT_URI'),
    ],

    'google_drive' => [
        'credentials_path' => env('GOOGLE_DRIVE_CREDENTIALS_PATH'),
        'folder_id' => env('GOOGLE_DRIVE_SHARED_FOLDER_ID', '1Ocn0ETqzFEs5mHPAqCn67qNRtG_cXWpa'),
        'shared_folder_id' => env('GOOGLE_DRIVE_SHARED_FOLDER_ID', '1Ocn0ETqzFEs5mHPAqCn67qNRtG_cXWpa'),
    ],

    'ai_worker' => [
        'enabled' => (bool) env('AI_WORKER_ENABLED', true),
        'url' => env('AI_WORKER_URL', 'http://127.0.0.1:8001'),
        'timeout' => (int) env('AI_WORKER_TIMEOUT', 60),
    ],

    'ipa' => [
        'dictionary_api_url' => env('IPA_DICTIONARY_API_URL', 'https://api.dictionaryapi.dev/api/v2/entries/en'),
        'http_connect_timeout' => (int) env('IPA_HTTP_CONNECT_TIMEOUT', 3),
        'http_timeout' => (int) env('IPA_HTTP_TIMEOUT', 5),
        'cache_ttl_seconds' => (int) env('IPA_CACHE_TTL_SECONDS', 2592000),
        'refresh_cooldown_seconds' => (int) env('IPA_REFRESH_COOLDOWN_SECONDS', 10),
        'dictionary_dir' => storage_path('app/dictionaries'),
        'espeak_enabled' => (bool) env('IPA_ESPEAK_ENABLED', true),
        'espeak_binary' => env('IPA_ESPEAK_BINARY', 'espeak-ng'),
        'espeak_timeout' => (int) env('IPA_ESPEAK_TIMEOUT', 4),
    ],

];
