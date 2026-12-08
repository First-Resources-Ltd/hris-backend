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

    'slack' => [
        'notifications' => [
            'bot_user_oauth_token' => env('SLACK_BOT_USER_OAUTH_TOKEN'),
            'channel' => env('SLACK_BOT_USER_DEFAULT_CHANNEL'),
        ],
    ],

    // Secret for the /cron routes (header X-Cron-Secret). Empty = the routes answer 404.
    'cron' => [
        'secret' => (string) env('CRON_SECRET', ''),
    ],

    // api-users-new, owner of the access keys (see docs/access-check.md). No trailing slash.
    'users_api' => [
        'url' => rtrim((string) env('USERS_API_URL'), '/'),
    ],

    // copied from api-employee-self-service (config/services.php)
    'portal_recruitment' => [
        'url' => rtrim((string) env('PORTAL_RECRUITMENT_URL'), '/'),
        'internal_key' => (string) env('INTERNAL_API_KEY', ''),
    ],

];
