<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class EnsureUserIsActive
{
    /**
     * Handle an incoming request.
     * Ensures that the authenticated user is active before allowing access
     *
     * @param  \Closure(\Illuminate\Http\Request): (\Symfony\Component\HttpFoundation\Response)  $next
     */
    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();

        if (!$user) {
            return response()->json([
                'success' => false,
                'message' => 'Unauthenticated.'
            ], 401);
        }

        if (!$user->is_active) {
            // Revoke current token
            $request->user()->currentAccessToken()->delete();

            return response()->json([
                'success' => false,
                'message' => 'Your account has been deactivated. Please contact administrator.',
                'error_code' => 'USER_INACTIVE'
            ], 403);
        }

        // Check if user is soft deleted
        if ($user->trashed()) {
            $request->user()->currentAccessToken()->delete();

            return response()->json([
                'success' => false,
                'message' => 'Your account no longer exists. Please contact administrator.',
                'error_code' => 'USER_DELETED'
            ], 403);
        }

        return $next($request);
    }
}
