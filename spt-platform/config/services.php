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
        'driver' => env('CHATBOT_DRIVER', 'groq'),
        // Each trainee's daily limit (App\Services\GroqQuota): after their equal share
        // of the Groq plan, up to max_per_day in all while more than reserve_percent
        // of the plan is still free. There is no limit per minute.
        'max_per_day' => env('CHATBOT_MAX_PER_DAY', 20),
        'reserve_percent' => env('CHATBOT_RESERVE_PERCENT', 25),
    ],

    // Groq (groq.com), used when CHATBOT_DRIVER=groq (App\Services\GroqLessonAssistant).
    'groq' => [
        'key' => env('GROQ_API_KEY'),
        'model' => env('GROQ_MODEL', 'openai/gpt-oss-120b'),
        'base_url' => env('GROQ_BASE_URL', 'https://api.groq.com/openai/v1'),
        // Shown on the admin "AI chatbot" tab. Prices are from groq.com/pricing
        // (on the free plan they only feed the "at paid prices" estimate).
        'tier' => env('GROQ_TIER', 'free'),          // free | paid
        // Requests per day on the plan, shared equally between trainees. Leave
        // empty to use the limit Groq reports for the plan the key belongs to.
        'daily_limit' => env('GROQ_DAILY_LIMIT'),    // requests per day
        'price_input' => env('GROQ_PRICE_INPUT'),    // USD per 1M input tokens
        'price_output' => env('GROQ_PRICE_OUTPUT'),  // USD per 1M output tokens
    ],

];
