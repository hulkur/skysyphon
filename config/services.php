<?php

declare(strict_types=1);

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

    'jetstream' => [
        'hosts' => array_filter(explode(',', (string) env('JETSTREAM_HOSTS', 'jetstream2.us-east.bsky.network,jetstream1.us-east.bsky.network,jetstream1.us-west.bsky.network,jetstream2.us-west.bsky.network'))),
        'timeout' => (int) env('JETSTREAM_TIMEOUT', 30),
        'max_run_seconds' => (int) env('JETSTREAM_MAX_RUN_SECONDS', 240),
        'max_events' => (int) env('JETSTREAM_MAX_EVENTS', 2_000_000),
        'refresh_interval_minutes' => 15,
    ],

    'bluesky' => [
        'appview_url' => env('BLUESKY_APPVIEW_URL', 'https://public.api.bsky.app'),
        'profile_refresh_hours' => 24,
    ],

    'slack' => [
        'notifications' => [
            'bot_user_oauth_token' => env('SLACK_BOT_USER_OAUTH_TOKEN'),
            'channel' => env('SLACK_BOT_USER_DEFAULT_CHANNEL'),
        ],
    ],

];
