<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Symfony\Component\HttpFoundation\Response;

class PortalOwnerOnly
{
    /**
     * Handle an incoming request.
     * 
     * Restricts access to Portal Owners only.
     *
     * @param  \Closure(\Illuminate\Http\Request): (\Symfony\Component\HttpFoundation\Response)  $next
     */
    public function handle(Request $request, Closure $next): Response
    {
        try {
            $user = $request->user();
            
            // Debug logging
            \Log::info('PortalOwnerOnly middleware check', [
                'has_user' => $user ? 'YES' : 'NO',
                'user_id' => $user?->id,
                'user_name' => $user?->name,
                'user_phone' => $user?->phone,
            ]);
            
            if (!$user) {
                \Log::warning('PortalOwnerOnly: No authenticated user');
                return response()->json(['error' => 'Unauthenticated'], 401);
            }

            // Force fresh load of roles
            $user->load('roles');
            $roles = $user->roles()->pluck('role')->toArray();
            $hasPortalOwnerRole = $user->hasRole('portal_owner');
            
            \Log::info('PortalOwnerOnly role check', [
                'user_id' => $user->id,
                'roles' => $roles,
                'hasPortalOwnerRole' => $hasPortalOwnerRole
            ]);

            if (!$hasPortalOwnerRole) {
                \Log::warning('PortalOwnerOnly: User does not have portal_owner role', [
                    'user_id' => $user->id,
                    'roles_found' => $roles
                ]);
                return response()->json([
                    'error' => 'Access denied',
                    'message' => 'This feature is restricted to Portal Owners only.',
                    'user_roles' => $roles
                ], 403);
            }

            \Log::info('PortalOwnerOnly: Access granted');

            // Add portal owner context to request
            $request->merge([
                'is_portal_owner' => true,
                'user_business_id' => null // Portal owners work across all businesses
            ]);

            return $next($request);
        } catch (\Exception $e) {
            \Log::error('PortalOwnerOnly middleware error: ' . $e->getMessage(), [
                'trace' => $e->getTraceAsString()
            ]);
            return response()->json([
                'error' => 'Middleware error',
                'message' => $e->getMessage()
            ], 500);
        }
    }
}