<?php

use App\Http\Middleware\AuthJwt;
use App\Http\Middleware\SecurityHeaders;
use App\Support\ApiError;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Http\Exceptions\ThrottleRequestsException;
use Illuminate\Validation\ValidationException;
use Illuminate\Support\Facades\Route;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        api: __DIR__.'/../routes/api.php',
        commands: __DIR__.'/../routes/console.php',
        apiPrefix: '',          // keep the Flask URLs (/auth/login, /orders, ...)
        health: '/up',
        then: function (): void {
            // UI pages: stateless like the API (no session/CSRF needed, auth is the JWT)
            Route::middleware([])->group(base_path('routes/pages.php'));
        },
    )
    ->withMiddleware(function (Middleware $middleware): void {
        $middleware->alias(['auth.jwt' => AuthJwt::class]);
        $middleware->append(SecurityHeaders::class); // CSP + nosniff on every response (pages and API)
        // The app is only reachable through the host's edge proxy (Railway), which sets X-Forwarded-For.
        // Without this every visitor would share the proxy's IP and the per-IP rate limits would be global.
        $middleware->trustProxies(at: '*');
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        $exceptions->dontReport(ApiError::class);
        $exceptions->shouldRenderJsonWhen(fn () => true); // pure JSON API
        $exceptions->render(
            fn (ApiError $e) => response()->json(['error' => $e->getMessage()], $e->status)
        );
        // Form validation ($request->validate): same {"error": ...} shape (first message), status stays 422.
        // Without this the browser only sees Laravel's {"message","errors"} and shows "HTTP 422".
        $exceptions->render(
            fn (ValidationException $e) => response()->json(
                ['error' => (string) collect($e->errors())->flatten()->first()], $e->status
            )
        );
        // Rate limit hit: same {"error": ...} shape as every other API error, keeps the Retry-After header.
        $exceptions->render(
            fn (ThrottleRequestsException $e) => response()->json(
                ['error' => 'Too many attempts. Try again later.'], 429, $e->getHeaders()
            )
        );
    })->create();
