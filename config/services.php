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

    'google_calendar' => [
        'driver' => env('GOOGLE_CALENDAR_DRIVER', 'null'),
        'client_id' => env('GOOGLE_CALENDAR_CLIENT_ID'),
        'client_secret' => env('GOOGLE_CALENDAR_CLIENT_SECRET'),
        'redirect' => env('GOOGLE_CALENDAR_REDIRECT_URI'),
    ],

    'fluvia' => [
        'driver' => env('FLUVIA_ERP_DRIVER', 'null'),
        'webhook_tolerance_seconds' => (int) env('FLUVIA_WEBHOOK_TOLERANCE_SECONDS', 300),
    ],

    'fluvia_saas' => [
        'driver' => env('FLUVIA_SAAS_DRIVER', env('FLUVIA_ERP_DRIVER', 'null')),
        'webhook_tolerance_seconds' => (int) env('FLUVIA_SAAS_WEBHOOK_TOLERANCE_SECONDS', 300),
    ],

    'dian' => [
        'driver' => env('DIAN_FEV_DRIVER', 'null'),
        'base_url' => env('DIAN_FEV_BASE_URL', ''),
        'token' => env('DIAN_FEV_TOKEN', ''),
        'invoice_prefix' => env('DIAN_FEV_PREFIX', 'CLIN'),
        'timeout_seconds' => (int) env('DIAN_FEV_TIMEOUT_SECONDS', 15),
    ],

    'muv' => [
        'driver' => env('MUV_RIPS_DRIVER', 'null'),
        'mode' => env('MUV_RIPS_MODE', 'gateway'),
        'base_url' => env('MUV_RIPS_BASE_URL', ''),
        'token' => env('MUV_RIPS_TOKEN', ''),
        'sispro_user' => env('MUV_RIPS_SISPRO_USER', ''),
        'sispro_password' => env('MUV_RIPS_SISPRO_PASSWORD', ''),
        'timeout_seconds' => (int) env('MUV_RIPS_TIMEOUT_SECONDS', 20),
    ],

    'support_channels' => [
        'driver' => env('SUPPORT_CHANNELS_DRIVER', 'null'),
    ],

];
