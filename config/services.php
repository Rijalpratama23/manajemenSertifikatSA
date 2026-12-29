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

    'subot' => [
        'base_url' => env('SUBOT_API_BASE_URL'),
        'api_token' => env('SUBOT_API_TOKEN'),
        'v2_sync_enabled' => env('SUBOT_V2_SYNC_ENABLED', false),
        'sso' => [
            'client_id' => env('SUBOT_SSO_CLIENT_ID'),
            'redirect_uri' => env('SUBOT_SSO_REDIRECT_URI'),
            'authorization_url' => env('SUBOT_OAUTH_AUTHORIZATION_URL'),
            'token_url' => env('SUBOT_OAUTH_TOKEN_URL'),
            'identity_url' => env('SUBOT_OAUTH_IDENTITY_URL'),
            'issuer' => env('SUBOT_OAUTH_ISSUER'),
            'scope' => env('SUBOT_SSO_SCOPE', 'sso:profile'),
        ],
        'api_oauth' => [
            'token_url' => env('SUBOT_API_OAUTH_TOKEN_URL'),
            'client_id' => env('SUBOT_API_OAUTH_CLIENT_ID'),
            'client_secret' => env('SUBOT_API_OAUTH_CLIENT_SECRET'),
            'scope' => env('SUBOT_API_OAUTH_SCOPE', 'certificate:students:read certificate:catalog:read'),
        ],
        'webhook_secret' => env('SUBOT_WEBHOOK_SECRET'),
        'webhook_timestamp_tolerance' => (int) env('SUBOT_WEBHOOK_TIMESTAMP_TOLERANCE', 300),
    ],

    'lms_skillin' => [
        'base_url' => env('LMS_SKILLIN_API_BASE_URL'),
        'api_token' => env('LMS_SKILLIN_API_TOKEN'),
        'webhook_secret' => env('LMS_SKILLIN_WEBHOOK_SECRET'),
        'webhook_timestamp_tolerance' => (int) env('LMS_SKILLIN_WEBHOOK_TIMESTAMP_TOLERANCE', 300),
    ],

];
