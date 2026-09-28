<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class CheckUserRole
{
    /**
     * Handle an incoming request.
     * Validates that the authenticated user has the required role(s)
     *
     * @param  \Closure(\Illuminate\Http\Request): (\Symfony\Component\HttpFoundation\Response)  $next
     * @param  string  ...$roles
     */
    public function handle(Request $request, Closure $next, string ...$roles): Response
    {
        $user = $request->user();

        if (!$user) {
            return response()->json([
                'success' => false,
                'message' => 'Unauthenticated.'
            ], 401);
        }

        // Ensure roles are loaded (in case Sanctum didn't eager load them)
        if (!$user->relationLoaded('roles')) {
            $user->load('roles');
        }

        // Check if user has any of the specified roles
        $userRoles = $user->roles->pluck('role')->toArray();
        
        if (empty(array_intersect($roles, $userRoles))) {
            return response()->json([
                'success' => false,
                'message' => 'You do not have permission to access this resource.',
                'error_code' => 'INSUFFICIENT_PERMISSIONS',
                'required_roles' => $roles,
                'user_roles' => $userRoles
            ], 403);
        }

        return $next($request);
    }
}
