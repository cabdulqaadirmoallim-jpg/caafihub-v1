<?php

use App\Http\Controllers\AdminController;
use App\Http\Controllers\AuthController;
use App\Http\Controllers\ListingController;
use App\Http\Controllers\MetaController;
use App\Http\Controllers\MedicineController;
use App\Http\Controllers\OrderController;
use Illuminate\Support\Facades\Route;

// Same URLs as the Flask API (no /api prefix — see bootstrap/app.php).

// auth
// Separate account and IP budgets prevent shared-network login lockouts.
\Illuminate\Support\Facades\RateLimiter::for('caafihub-login', function (\Illuminate\Http\Request $request) {
    $email = $request->input('email');
    $email = is_string($email) ? mb_strtolower(trim(strip_tags($email))) : '';
    return [
        \Illuminate\Cache\RateLimiting\Limit::perMinute(30)->by('login-ip:'.$request->ip()),
        \Illuminate\Cache\RateLimiting\Limit::perMinute(5)->by('login-account:'.$request->ip().':'.hash('sha256', $email)),
    ];
});
Route::post('/auth/register', [AuthController::class, 'register'])->middleware('throttle:5,1,register');
Route::post('/auth/login', [AuthController::class, 'login'])->middleware('throttle:caafihub-login');
Route::get('/me', [AuthController::class, 'me'])->middleware('auth.jwt');

// public helper for the sign-up UI
Route::get('/meta/org-types', [MetaController::class, 'orgTypes']);

// catalog
Route::get('/medicines', [MedicineController::class, 'index']);
Route::post('/medicines', [MedicineController::class, 'store'])->middleware('auth.jwt:admin');

// listings & stock
Route::middleware('auth.jwt:verified')->group(function () {
    Route::post('/listings', [ListingController::class, 'store']);
    Route::post('/listings/{lid}/batches', [ListingController::class, 'addBatch'])->whereNumber('lid');
    Route::get('/my/inventory', [ListingController::class, 'inventory']);
    Route::get('/listings', [ListingController::class, 'search']);

    // orders
    Route::post('/orders', [OrderController::class, 'store']);
    Route::get('/orders', [OrderController::class, 'index']);
    Route::get('/orders/{oid}', [OrderController::class, 'show'])->whereNumber('oid');
    Route::post('/orders/{oid}/status', [OrderController::class, 'status'])->whereNumber('oid');
});

// admin
Route::middleware('auth.jwt:admin')->prefix('admin')->group(function () {
    Route::get('/orgs', [AdminController::class, 'orgs']);
    Route::post('/orgs/{oid}/status', [AdminController::class, 'setOrgStatus'])->whereNumber('oid');
    Route::get('/trade-relationships', [AdminController::class, 'trade']);
    Route::post('/trade-relationships', [AdminController::class, 'setTrade']);
});
