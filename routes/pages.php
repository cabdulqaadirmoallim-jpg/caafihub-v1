<?php

use Illuminate\Support\Facades\Route;

/*
 | UI pages (Blade + Alpine). They are plain shells: all data comes from the JSON API with the
 | JWT kept in localStorage, and each dashboard redirects itself if the logged-in role doesn't match.
 | Loaded without the session/CSRF middleware group (see bootstrap/app.php).
 */
Route::view('/', 'landing');
Route::view('/login', 'auth.login');
Route::view('/register', 'auth.register');
Route::view('/forgot-password', 'auth.forgot');
Route::view('/reset-password', 'auth.reset');
Route::view('/security', 'auth.security');

Route::view('/customer', 'dash.customer');
Route::view('/retailer', 'dash.retailer');
Route::view('/clinic', 'dash.clinic');
Route::view('/wholesaler', 'dash.wholesaler');
Route::view('/admin', 'dash.admin');
