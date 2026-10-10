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

        // SECURITY (audit C3): lock the tenant context to the authenticated user's
        // own business. X-Business-Context / X-Branch-Context headers may only steer
        // the context for portal owners; a business_owner or staff member must never
        // be allowed to scope queries to another business.
        $request->attributes->set('portal_business_context', $user->business_id);

        // Validate any branch context: it must belong to the user's own business.
        $branchId = $request->attributes->get('portal_branch_context');
        if ($branchId) {
            $branch = \App\Models\Branch::find($branchId);
            if (!$branch || $branch->business_id !== $user->business_id) {
                return response()->json([
                    'error' => 'Invalid branch context',
                    'message' => 'Branch does not belong to your business.'
                ], 403);
            }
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