<?php

return [
    /*
     | JWT (HS256) signing secret. Set CAAFIHUB_SECRET in production.
     | Flask generated a random secret per process; PHP runs one process per request/worker,
     | so the fallback here is derived from APP_KEY instead (never a known default).
     | Using the same CAAFIHUB_SECRET as the Flask app keeps already-issued tokens valid.
     */
    'secret' => env('CAAFIHUB_SECRET') ?: hash_hmac('sha256', 'caafihub-jwt', (string) env('APP_KEY', '')),

    /* Batches closer to expiry than this many days are not sold (pharma safety). */
    'min_shelf_days' => (int) env('CAAFIHUB_MIN_SHELF_DAYS', 30),

    /* Display currency for the UI only (the API works in integer cents). */
    'currency' => env('CAAFIHUB_CURRENCY', 'USD'),
];
