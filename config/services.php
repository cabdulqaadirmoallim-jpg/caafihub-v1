<?php

return [
    'supabase' => [
        'enabled' => env('SUPABASE_AUTH_ENABLED', false),
        'url' => env('SUPABASE_URL'),
        'publishable_key' => env('SUPABASE_PUBLISHABLE_KEY'),
    ],
];
