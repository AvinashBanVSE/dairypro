<?php

declare(strict_types=1);

namespace App\Http\Middleware;

use Illuminate\Auth\Middleware\Authenticate as Middleware;

class Authenticate extends Middleware
{
    /**
     * Get the path the user should be redirected to when they are not authenticated.
     * For API requests, return null so a 401 JSON response is sent instead of redirecting.
     */
    protected function redirectTo($request): ?string
    {
        if ($request->expectsJson() || $request->is('api/*')) {
            return null; // cause 401 Unauthorized without redirect
        }

        // Fallback for web routes (not used in SPA API flow)
        return route('login');
    }
}
