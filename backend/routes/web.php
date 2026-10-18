<?php

declare(strict_types=1);

use Illuminate\Support\Facades\Route;

Route::get('/', function () {
    return response()->json([
        'success' => true,
        'message' => 'DairyPro API is running',
        'api_base' => '/api/v1',
    ]);
});

// Provide a named 'login' route for framework redirects (e.g., unauthenticated web requests).
// Our SPA handles login on the frontend at /login; this backend route is only a placeholder to avoid errors.
Route::get('/login', function () {
    return response()->json(['message' => 'Please use the SPA login at /login on the frontend.'], 200);
})->name('login');
