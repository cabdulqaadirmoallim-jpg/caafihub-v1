<?php

use App\Http\Middleware\AuthJwt;
use App\Http\Middleware\SecurityHeaders;
use App\Support\ApiError;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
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
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        $exceptions->dontReport(ApiError::class);
        $exceptions->shouldRenderJsonWhen(fn () => true); // pure JSON API
        $exceptions->render(
            fn (ApiError $e) => response()->json(['error' => $e->getMessage()], $e->status)
        );
    })->create();
