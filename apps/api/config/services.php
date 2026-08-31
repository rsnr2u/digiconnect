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

    // apps/intelligence (Python/FastAPI) -- crawler (Phase 4), later
    // SEO/AI analysis. Distinct from a future `ai_gateway` entry (spec
    // §3's LLM provider abstraction, Phase 7+): this is the crawler/
    // analysis compute service, not an LLM vendor.
    'intelligence' => [
        'url' => env('INTELLIGENCE_SERVICE_URL', 'http://python-ai:8001'),
        'timeout' => (int) env('INTELLIGENCE_SERVICE_TIMEOUT', 600),
    ],

    // spec §3/§39's payment abstraction (Phase 12) -- both null in this
    // dev environment (no real Stripe account), which is the expected,
    // disclosed state; `StripePaymentGateway` degrades to
    // `PaymentGatewayUnavailableException` rather than faking a
    // checkout. See docs/billing.md.
    'stripe' => [
        'secret' => env('STRIPE_SECRET'),
        'webhook_secret' => env('STRIPE_WEBHOOK_SECRET'),
    ],

];
