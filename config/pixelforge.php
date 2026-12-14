<?php

return [

    /*
    |--------------------------------------------------------------------------
    | Pixelforge API
    |--------------------------------------------------------------------------
    |
    | Use one API key per environment: each key has its own webhook URL,
    | signing secret and /v1/usage report, so local and production costs
    | can be reconciled independently.
    |
    */

    'base_url' => env('PIXELFORGE_BASE_URL', 'https://pixelforge.promptedit.dev/v1'),

    'api_key' => env('PIXELFORGE_API_KEY'),

    'webhook_secret' => env('PIXELFORGE_WEBHOOK_SECRET'),

    // Pixelforge signs every delivery with a fresh timestamp; older ones are replays.
    'webhook_tolerance_seconds' => 300,

    'timeout_seconds' => 15,

    /*
    |--------------------------------------------------------------------------
    | Billing
    |--------------------------------------------------------------------------
    */

    // What the user pays on top of the Pixelforge cost, in percent.
    'markup_percent' => 25,

    // GET /v1/pricing is cached; generations are billed at the rates
    // Pixelforge returns when the generation is created, not these.
    'pricing_cache_seconds' => 300,

    // Fake "Buy credits" top-up amount, in US dollars.
    'top_up_usd' => '5.00',

    /*
    |--------------------------------------------------------------------------
    | Submission retries
    |--------------------------------------------------------------------------
    |
    | 503 overloaded, 429 rate_limit_exceeded, 5xx and network errors are
    | retried with the same Idempotency-Key, at most `max_attempts` times.
    | 429 concurrency_limit_exceeded is normal back-pressure (3 generations
    | at once per account): it is retried without counting as an attempt,
    | until the generation has waited `give_up_after_minutes`.
    |
    */

    'submit' => [
        'max_attempts' => 5,
        'give_up_after_minutes' => 30,
    ],

    /*
    |--------------------------------------------------------------------------
    | Polling fallback
    |--------------------------------------------------------------------------
    |
    | Webhooks are not guaranteed. Every minute the scheduler re-reads
    | generations that are still queued or processing and haven't changed
    | for this many seconds.
    |
    */

    'poll_after_seconds' => (int) env('PIXELFORGE_POLL_AFTER_SECONDS', 120),

    /*
    |--------------------------------------------------------------------------
    | Seeded accounts
    |--------------------------------------------------------------------------
    */

    'seed' => [
        'admin_email' => env('SEED_ADMIN_EMAIL', 'admin@example.com'),
        'admin_password' => env('SEED_ADMIN_PASSWORD'),
        'demo_email' => env('SEED_DEMO_EMAIL', 'demo@example.com'),
        'demo_password' => env('SEED_DEMO_PASSWORD'),
    ],

];
