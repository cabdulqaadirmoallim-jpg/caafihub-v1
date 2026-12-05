<?php

namespace App\Providers;

use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        //
    }

    public function boot(): void
    {
        // Limits are read from config on every request, so tests (and env vars) can change them.
        RateLimiter::for('auth-login', function (Request $request) {
            $raw = $request->isJson() ? $request->json('email') : null;
            $email = is_string($raw) ? mb_strtolower(trim($raw)) : '';
            return [
                Limit::perMinute(config('caafihub.rate_limits.login_per_email'))->by('login-email:' . sha1($email)),
                Limit::perMinute(config('caafihub.rate_limits.login_per_ip'))->by('login-ip:' . $request->ip()),
            ];
        });
        RateLimiter::for('auth-register', fn (Request $request) =>
            Limit::perMinute(config('caafihub.rate_limits.register_per_ip'))->by('register-ip:' . $request->ip()));
        RateLimiter::for('auth-refresh', fn (Request $request) =>
            Limit::perMinute(config('caafihub.rate_limits.refresh_per_ip'))->by('refresh-ip:' . $request->ip()));
        RateLimiter::for('auth-forgot', function (Request $request) {
            $raw = $request->isJson() ? $request->json('email') : null;
            $email = is_string($raw) ? mb_strtolower(trim($raw)) : '';
            return [
                // few emails per address, so nobody can flood someone's inbox with reset links
                Limit::perHour(config('caafihub.rate_limits.forgot_per_email_per_hour'))->by('forgot-email:' . sha1($email)),
                Limit::perMinute(config('caafihub.rate_limits.forgot_per_ip'))->by('forgot-ip:' . $request->ip()),
            ];
        });
        RateLimiter::for('auth-reset', fn (Request $request) =>
            Limit::perMinute(config('caafihub.rate_limits.reset_per_ip'))->by('reset-ip:' . $request->ip()));
    }
}
