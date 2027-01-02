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

    'publish_task_driver' => env('PUBLISH_TASK_DRIVER', 'database'),

    'qstash' => [
        'enabled' => env('QSTASH_ENABLED', false),
        'production_enabled' => env('QSTASH_PRODUCTION_ENABLED', false),
        'outbox_enabled' => env('QSTASH_OUTBOX_ENABLED', false),
        'recovery_enabled' => env('QSTASH_RECOVERY_ENABLED', false),
        'recovery_limit' => (int) env('QSTASH_RECOVERY_LIMIT', 25),
        'recovery_seconds' => (int) env('QSTASH_RECOVERY_SECONDS', 5),
        'insights_enabled' => env('QSTASH_INSIGHTS_ENABLED', false),
        'insights_limit' => filter_var(env('QSTASH_INSIGHTS_LIMIT', 20), FILTER_VALIDATE_INT),
        'insights_seconds' => filter_var(env('QSTASH_INSIGHTS_SECONDS', 10), FILTER_VALIDATE_INT),
        'url' => env('QSTASH_URL'),
        'token' => env('QSTASH_TOKEN'),
        'current_signing_key' => env('QSTASH_CURRENT_SIGNING_KEY'),
        'next_signing_key' => env('QSTASH_NEXT_SIGNING_KEY'),
        'callback_url' => env('QSTASH_CALLBACK_URL'),
        'max_delay_days' => filter_var(env('QSTASH_MAX_DELAY_DAYS', 6), FILTER_VALIDATE_INT),
        'connect_timeout' => filter_var(env('QSTASH_CONNECT_TIMEOUT', 5), FILTER_VALIDATE_INT),
        'request_timeout' => filter_var(env('QSTASH_REQUEST_TIMEOUT', 10), FILTER_VALIDATE_INT),
    ],

    'meta' => [
        'app_id' => env('META_APP_ID'),
        'app_secret' => env('META_APP_SECRET'),
        'config_id' => env('META_CONFIG_ID'),
        'redirect_uri' => env('META_REDIRECT_URI'),
        'graph_version' => env('META_GRAPH_VERSION', 'v27.0'),
        'facebook_schedule_feed' => env('META_FACEBOOK_SCHEDULE_FEED', true),
        'facebook_schedule_reels' => env('META_FACEBOOK_SCHEDULE_REELS', false),
        'facebook_reel_covers' => env('META_FACEBOOK_REEL_COVERS', false),
        'media_base_url' => env('META_MEDIA_BASE_URL'),
    ],

    'slack' => [
        'notifications' => [
            'bot_user_oauth_token' => env('SLACK_BOT_USER_OAUTH_TOKEN'),
            'channel' => env('SLACK_BOT_USER_DEFAULT_CHANNEL'),
        ],
    ],

    'reports' => [
        'enabled' => (bool) env('REPORTS_ENABLED', false),
        'driver' => (string) env('REPORTS_DRIVER', 'scheduler'),
        'cron_token' => env('CRON_TOKEN'),
        'disk' => (string) env('REPORTS_DISK', 'reports'),
        'budget_seconds' => (int) env('REPORTS_BUDGET_SECONDS', 20),
        'meta_timeout_seconds' => (int) env('REPORTS_META_TIMEOUT_SECONDS', 8),
        'ai_timeout_seconds' => (int) env('REPORTS_AI_TIMEOUT_SECONDS', 15),
        'ai_enabled' => (bool) env('REPORTS_AI_ENABLED', false),
        'ai_provider' => (string) env('REPORTS_AI_PROVIDER', 'openai'),
        'ai_base_url' => (string) env('REPORTS_AI_BASE_URL', 'https://api.openai.com/v1'),
        'ai_model' => (string) env('REPORTS_AI_MODEL', 'gpt-5.4-mini'),
        'ai_api_key' => env('REPORTS_AI_API_KEY') ?: env('OPENAI_API_KEY'),
    ],

];
