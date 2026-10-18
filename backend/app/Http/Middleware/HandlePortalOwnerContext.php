<?php

declare(strict_types=1);

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class HandlePortalOwnerContext
{
    /**
     * Handle an incoming request.
     *
     * Extract business and branch context from headers for portal owners
     * and store them in request attributes for use by controllers and scopes.
     *
     * @param  \Closure(\Illuminate\Http\Request): (\Symfony\Component\HttpFoundation\Response)  $next
     */
    public function handle(Request $request, Closure $next): Response
    {
        $businessId = $request->header('X-Business-Context');
        $branchId = $request->header('X-Branch-Context');

        // Store in request attributes for global access
        if ($businessId) {
            $request->attributes->set('portal_business_context', $businessId);
        }

        if ($branchId) {
            $request->attributes->set('portal_branch_context', $branchId);
        }

        return $next($request);
    }
}
