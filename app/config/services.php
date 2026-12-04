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

    /*
     * Chrome reporter extension (M23): IDs allowed to receive a token, comma-separated. Empty means any ID in the
     * local environment (unpacked development builds) and none anywhere else.
     */
    'extension' => [
        'ids' => array_values(array_filter(array_map('trim', explode(',', (string) env('EXTENSION_IDS', ''))))),
    ],

    /*
     * PRD assistant (M11): any OpenAI-compatible Chat Completions API with tool calling. Empty key hides the feature.
     */
    'ai' => [
        'url' => env('AI_API_URL'),
        'key' => env('AI_API_KEY'),
        'model' => env('AI_MODEL'),
        'timeout' => (int) env('AI_TIMEOUT', 120),
    ],

];
