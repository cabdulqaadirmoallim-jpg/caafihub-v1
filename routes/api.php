<?php

use App\Http\Controllers\AdminController;
use App\Http\Controllers\AdminOperationsController;
use App\Http\Controllers\AuthController;
use App\Http\Controllers\CreditController;
use App\Http\Controllers\FinanceController;
use App\Http\Controllers\ListingController;
use App\Http\Controllers\MetaController;
use App\Http\Controllers\MedicineController;
use App\Http\Controllers\OrderController;
use Illuminate\Support\Facades\Route;

// Same URLs as the Flask API (no /api prefix — see bootstrap/app.php).

// auth
Route::post('/auth/register', [AuthController::class, 'register'])->middleware('throttle:auth-register');
Route::post('/auth/login', [AuthController::class, 'login'])->middleware('throttle:auth-login');
Route::post('/auth/refresh', [AuthController::class, 'refresh'])->middleware('throttle:auth-refresh');
Route::post('/auth/forgot', [AuthController::class, 'forgot'])->middleware('throttle:auth-forgot');
Route::post('/auth/reset', [AuthController::class, 'resetPassword'])->middleware('throttle:auth-reset');
Route::post('/auth/logout', [AuthController::class, 'logout'])->middleware('auth.jwt');
Route::get('/me', [AuthController::class, 'me'])->middleware('auth.jwt');
Route::post('/me/location', [AuthController::class, 'setLocation'])->middleware('auth.jwt');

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
    Route::get('/orders/{oid}/reorder', [OrderController::class, 'reorder'])->whereNumber('oid');
    Route::post('/orders/{oid}/status', [OrderController::class, 'status'])->whereNumber('oid');
    Route::post('/orders/{oid}/paid', [OrderController::class, 'markPaid'])->whereNumber('oid');
    Route::post('/orders/{oid}/driver', [OrderController::class, 'driver'])->whereNumber('oid');

    Route::get('/orders/{oid}/finance', [FinanceController::class, 'partySummary'])->whereNumber('oid');

    // business credit (pay later)
    Route::get('/credit', [CreditController::class, 'index']);
    Route::post('/credit', [CreditController::class, 'upsert']);
});

// admin: scope is resolved from the local user record, not token metadata.
Route::middleware('auth.jwt:admin-review')->prefix('admin')->group(function () {
    Route::get('/orgs', [AdminController::class, 'orgs']);
    Route::post('/orgs/{oid}/status', [AdminController::class, 'setOrgStatus'])->whereNumber('oid');
});
Route::get('/admin/orders', [AdminOperationsController::class, 'orders'])->middleware('auth.jwt:admin-orders');
Route::middleware('auth.jwt:admin')->prefix('admin')->group(function () {
    Route::post('/finance/orders/{oid}/payment', [FinanceController::class, 'payment'])->whereNumber('oid');
    Route::post('/finance/orders/{oid}/refund', [FinanceController::class, 'refund'])->whereNumber('oid');
    Route::post('/finance/orders/{oid}/settlement', [FinanceController::class, 'settlement'])->whereNumber('oid');
    Route::get('/finance/orders/{oid}/reconciliation', [FinanceController::class, 'reconciliation'])->whereNumber('oid');
    Route::get('/risks/credit', [AdminOperationsController::class, 'creditRisk']);
    Route::get('/risks/expiry', [AdminOperationsController::class, 'expiryRisk']);
    Route::get('/trade-relationships', [AdminController::class, 'trade']);
    Route::post('/trade-relationships', [AdminController::class, 'setTrade']);
    Route::get('/audit-log', [AdminController::class, 'auditLog']);
});
