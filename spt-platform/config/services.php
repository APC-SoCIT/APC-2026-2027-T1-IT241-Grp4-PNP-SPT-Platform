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

    'resend' => [
        'key' => env('RESEND_KEY'),
    ],

    'slack' => [
        'notifications' => [
            'bot_user_oauth_token' => env('SLACK_BOT_USER_OAUTH_TOKEN'),
            'channel' => env('SLACK_BOT_USER_DEFAULT_CHANNEL'),
        ],
    ],

    // Which provider answers the lesson chatbot (see AppServiceProvider).
    'chatbot' => [
        'driver' => env('CHATBOT_DRIVER', 'gemini'),
    ],

    'gemini' => [
        'key' => env('GEMINI_API_KEY'),
        'model' => env('GEMINI_MODEL', 'gemini-3.5-flash-lite'),
        // Shown on the admin "AI assistant" page. Copy these from Google AI Studio
        // (rate limits) and Google's pricing page; nothing here changes how the
        // assistant behaves, so the next owner can edit them in .env.
        'tier' => env('GEMINI_TIER', 'free'),          // free | paid
        'daily_limit' => env('GEMINI_DAILY_LIMIT'),    // requests per day
        'price_input' => env('GEMINI_PRICE_INPUT'),    // USD per 1M input tokens
        'price_output' => env('GEMINI_PRICE_OUTPUT'),  // USD per 1M output tokens
    ],

    // xAI Grok, used when CHATBOT_DRIVER=grok (App\Services\GrokLessonAssistant).
    'grok' => [
        'key' => env('GROK_API_KEY'),
        'model' => env('GROK_MODEL', 'grok-4.20-0309-non-reasoning'),
        'base_url' => env('GROK_BASE_URL', 'https://api.grok.com/v1'),
        // For the admin "AI chatbot" tab, which reads only the GEMINI_* values
        // today. Copy them from the xAI console and pricing page.
        'tier' => env('GROK_TIER', 'free'),          // free | paid
        'daily_limit' => env('GROK_DAILY_LIMIT'),    // requests per day
        'price_input' => env('GROK_PRICE_INPUT'),    // USD per 1M input tokens
        'price_output' => env('GROK_PRICE_OUTPUT'),  // USD per 1M output tokens
    ],

];
