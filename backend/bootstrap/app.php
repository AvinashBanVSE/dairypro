<?php

declare(strict_types=1);

use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        api: __DIR__.'/../routes/api.php',
        apiPrefix: 'api',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
    )
    ->withCommands([
        __DIR__.'/../app/Console/Commands',
    ])
    ->withMiddleware(function (Middleware $middleware): void {
        // For unauthenticated requests, avoid redirecting API calls to a login route
        $middleware->redirectTo(function ($request) {
            if ($request->expectsJson() || $request->is('api/*')) {
                return null; // Return 401 JSON for API instead of redirect
            }

            return route('login');
        });
        // Register custom middleware aliases
        $middleware->alias([
            'auth' => \App\Http\Middleware\Authenticate::class,
            'user.active' => \App\Http\Middleware\EnsureUserIsActive::class,
            'user.role' => \App\Http\Middleware\CheckUserRole::class,
            'user.branch' => \App\Http\Middleware\CheckUserBranch::class,
            'role' => \App\Http\Middleware\CheckRole::class,
            'enforce.branch' => \App\Http\Middleware\EnforceBranchBinding::class,
            'enforce.business' => \App\Http\Middleware\EnforceBusinessBinding::class,
            'enforce.body.branch' => \App\Http\Middleware\EnforceBodyBranchContext::class,
            'validate.context' => \App\Http\Middleware\ValidateContextHeaders::class,
            'portal.owner' => \App\Http\Middleware\PortalOwnerOnly::class,
            'sanitize' => \App\Http\Middleware\SanitizeInput::class,
        ]);

        // Apply middleware to API routes
        $middleware->api(prepend: [
            \Illuminate\Routing\Middleware\ThrottleRequests::class.':api',
            \App\Http\Middleware\SanitizeInput::class,
            \App\Http\Middleware\ValidateContextHeaders::class,
            \App\Http\Middleware\HandlePortalOwnerContext::class,
        ]);
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        // Handle validation exceptions
        $exceptions->renderable(function (\Illuminate\Validation\ValidationException $e, $request) {
            if ($request->expectsJson()) {
                return response()->json([
                    'message' => 'Validation failed',
                    'errors' => $e->errors(),
                ], 422);
            }
        });

        // Handle database exceptions
        $exceptions->renderable(function (\Illuminate\Database\QueryException $e, $request) {
            if ($request->expectsJson()) {
                \Log::error('Database error', [
                    'message' => $e->getMessage(),
                    'sql' => $e->getSql(),
                    'bindings' => $e->getBindings(),
                ]);

                return response()->json([
                    'message' => env('APP_DEBUG') ? $e->getMessage() : 'Database operation failed',
                    'error' => 'Database error',
                ], 500);
            }
        });

        // Handle authentication exceptions
        $exceptions->renderable(function (\Illuminate\Auth\AuthenticationException $e, $request) {
            if ($request->expectsJson()) {
                return response()->json([
                    'message' => 'Unauthenticated',
                    'error' => 'Authentication required',
                ], 401);
            }
        });

        // Handle authorization exceptions
        $exceptions->renderable(function (\Illuminate\Auth\Access\AuthorizationException $e, $request) {
            if ($request->expectsJson()) {
                return response()->json([
                    'message' => 'This action is unauthorized',
                    'error' => 'Authorization failed',
                ], 403);
            }
        });

        // Handle model not found exceptions
        $exceptions->renderable(function (\Illuminate\Database\Eloquent\ModelNotFoundException $e, $request) {
            if ($request->expectsJson()) {
                return response()->json([
                    'message' => 'Resource not found',
                    'error' => 'Not found',
                ], 404);
            }
        });

        // Handle throttle exceptions (rate limiting)
        $exceptions->renderable(function (\Illuminate\Http\Exceptions\ThrottleRequestsException $e, $request) {
            if ($request->expectsJson()) {
                return response()->json([
                    'message' => 'Too many requests',
                    'error' => 'Rate limit exceeded',
                    'retry_after' => $e->getHeaders()['Retry-After'] ?? null,
                ], 429);
            }
        });
    })->create();
