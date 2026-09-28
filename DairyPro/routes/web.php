<?php

use Illuminate\Support\Facades\Route;

Route::get('/', function () {
    return view('welcome');
});

// Provide a named 'login' route for framework redirects (e.g., unauthenticated web requests).
// Our SPA handles login on the frontend at /login; this backend route is only a placeholder to avoid errors.
Route::get('/login', function () {
    return response()->json(['message' => 'Please use the SPA login at /login on the frontend.'], 200);
})->name('login');
