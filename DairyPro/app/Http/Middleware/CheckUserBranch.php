<?php

declare(strict_types=1);

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class CheckUserBranch
{
    /**
     * Handle an incoming request.
     * Ensures data access is restricted to user's branch (except for owners)
     *
     * @param  \Closure(\Illuminate\Http\Request): (\Symfony\Component\HttpFoundation\Response)  $next
     */
    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();

        if (! $user) {
            return response()->json([
                'success' => false,
                'message' => 'Unauthenticated.',
            ], 401);
        }

        // Portal owners and business owners can access all branches in their scope
        if ($user->hasAnyRole(['portal_owner', 'business_owner'])) {
            return $next($request);
        }

        // Check if branch_id is provided in request
        $requestedBranchId = $request->input('branch_id') ?? $request->route('branch_id');

        if ($requestedBranchId && $requestedBranchId !== $user->branch_id) {
            return response()->json([
                'success' => false,
                'message' => 'You do not have access to data from other branches.',
                'error_code' => 'BRANCH_ACCESS_DENIED',
            ], 403);
        }

        // Automatically add user's branch_id to request for filtering
        if (! $request->has('branch_id')) {
            $request->merge(['branch_id' => $user->branch_id]);
        }

        return $next($request);
    }
}
