<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Symfony\Component\HttpFoundation\Response;

class EnforceBusinessBinding
{
    /**
     * Handle an incoming request.
     * 
     * Ensures that Business Owners can only access data within their business scope.
     * Portal Owners have unrestricted access to all businesses.
     *
     * @param  \Closure(\Illuminate\Http\Request): (\Symfony\Component\HttpFoundation\Response)  $next
     */
    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();
        
        if (!$user) {
            return response()->json(['error' => 'Unauthenticated'], 401);
        }

        // Portal Owners have unrestricted access to all businesses
        if ($user->hasRole('portal_owner')) {
            $request->merge([
                'user_business_id' => null,
                'is_portal_owner' => true,
                'is_business_owner' => false
            ]);
            return $next($request);
        }

        // For all other users, enforce business-level binding
        if (!$user->business_id) {
            return response()->json([
                'error' => 'User not assigned to any business',
                'message' => 'Please contact your administrator.'
            ], 403);
        }

        // Add business context to request for controllers to use
        $request->merge([
            'user_business_id' => $user->business_id,
            'is_portal_owner' => false,
            'is_business_owner' => $user->hasRole('business_owner')
        ]);

        return $next($request);
    }
}