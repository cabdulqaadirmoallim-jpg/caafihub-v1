<?php

return [
    /*
     | Supabase Auth (accounts, passwords, access tokens). Laravel calls Supabase from the server only;
     | the browser never talks to Supabase directly (keeps the CSP connect-src 'self').
     | url:              https://<project-ref>.supabase.co
     | anon_key:         the project's publishable/anon key (password and refresh-token grants)
     | service_role_key: the secret/service_role key (creates users). Server-side only, never sent to the browser.
     | Access tokens are verified against the project's public signing keys (JWKS), cached for jwks_ttl seconds.
     */
    'supabase' => [
        'url'              => rtrim((string) env('SUPABASE_URL', ''), '/'),
        'anon_key'         => (string) env('SUPABASE_ANON_KEY', ''),
        'service_role_key' => (string) env('SUPABASE_SERVICE_ROLE_KEY', ''),
        'jwks_ttl'         => (int) env('SUPABASE_JWKS_TTL', 600),
        'timeout'          => (int) env('SUPABASE_TIMEOUT', 10),
    ],

    /*
     | Where the password-reset email link lands (the reset page). Must also be listed in Supabase under
     | Authentication > URL Configuration > Redirect URLs, or Supabase sends users to its Site URL instead.
     */
    'reset_url' => env('CAAFIHUB_RESET_URL', rtrim((string) env('APP_URL', ''), '/') . '/reset-password'),

    /* Batches closer to expiry than this many days are not sold (pharma safety). */
    'min_shelf_days' => (int) env('CAAFIHUB_MIN_SHELF_DAYS', 30),

    // No implicit commission rate: explicitly configure the approved basis points before recording money.
    // Commission and app fee are set by the Super Admin (fee engine: commission_rules, platform_fee_rules),
    // not here. CAAFIHUB_COMMISSION_BPS is no longer read.

    // Keep disabled until clinical licensing, privacy, retention and staging checks pass.
    'prescriptions' => ['enabled' => filter_var(env('CAAFIHUB_PRESCRIPTIONS_ENABLED', false), FILTER_VALIDATE_BOOLEAN)],

    // Enable only after enrollment/challenge UI and recovery procedure have been tested.
    'mfa' => ['required' => filter_var(env('CAAFIHUB_MFA_REQUIRED', false), FILTER_VALIDATE_BOOLEAN)],

    /* Display currency for the UI only (the API works in integer cents). */
    'currency' => env('CAAFIHUB_CURRENCY', 'USD'),

    /*
     | Rate limits for the public auth endpoints (requests per minute). Login is limited per email AND per IP,
     | so one attacker cannot try many passwords on one account, and one IP cannot try many accounts.
     | The per-IP limits are generous because many phones share one IP on mobile networks (carrier NAT).
     */
    'rate_limits' => [
        'login_per_email' => (int) env('CAAFIHUB_LOGIN_PER_EMAIL', 5),
        'login_per_ip'    => (int) env('CAAFIHUB_LOGIN_PER_IP', 30),
        'register_per_ip' => (int) env('CAAFIHUB_REGISTER_PER_IP', 10),
        'refresh_per_ip'  => (int) env('CAAFIHUB_REFRESH_PER_IP', 120),
        'forgot_per_email_per_hour' => (int) env('CAAFIHUB_FORGOT_PER_EMAIL', 3),
        'forgot_per_ip'   => (int) env('CAAFIHUB_FORGOT_PER_IP', 10),
        'reset_per_ip'    => (int) env('CAAFIHUB_RESET_PER_IP', 20),
    ],
];
