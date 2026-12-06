<?php

return [
    'telegram' => ['transport' => env('TELEGRAM_TRANSPORT', 'fake')],
    'gotenberg' => ['url' => env('GOTENBERG_URL', 'http://gotenberg:3000')],
    // Self-hosted RustDesk (hbbs/hbbr on the VPS). The key is the server's public key, not a secret.
    'rustdesk' => [
        'host' => env('RUSTDESK_HOST', '2.24.162.21'),
        'key' => env('RUSTDESK_KEY', 'yJM+o7ZlXkGlh5lxGx7CDFyqmVE51StTY+w5HoRKVnY='),
        'port' => (int) env('RUSTDESK_PORT', 21116),
        // Where the app asks hbbs for online status (defaults to host). Not loopback: hbbs treats loopback as its console.
        'status_host' => env('RUSTDESK_STATUS_HOST'),
    ],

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

];
