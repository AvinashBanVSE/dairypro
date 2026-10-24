<?php

declare(strict_types=1);

namespace App\Http\Middleware;

use App\Models\Branch;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Validate a branch_id supplied in the request body.
 *
 * {@see EnforceBusinessBinding} only checks the X-Branch-Context header, and
 * several controllers fall back to $request->input('branch_id') when the header
 * is absent. That fallback was previously returned verbatim, so a business
 * owner could write into another business's branch by omitting the header and
 * sending a foreign branch_id in the body.
 *
 * The body value is trusted only when it names a branch the actor may already
 * reach: a portal owner has unrestricted cross-business scope (unchanged), a
 * business owner must name a branch of their business, and staff must name
 * their assigned branch. The checks reuse the same predicates as
 * {@see EnforceBusinessBinding}, so the two entry points cannot drift apart.
 *
 * Precedence is unchanged: the validated header wins, because the controllers
 * that use this middleware read the header attribute first.
 *
 * Apply this only to branch-scoped WRITE endpoints. Read endpoints must keep
 * their legacy fallback, which exists to serve headerless portal/business-mode
 * requests with existing expectations.
 */
class EnforceBodyBranchContext
{
    public function handle(Request $request, Closure $next): Response
    {
        $branchId = $request->input('branch_id');

        if (! $branchId) {
            return $next($request);
        }

        // Header is authoritative and already validated by EnforceBusinessBinding.
        if ($request->attributes->get('portal_branch_context')) {
            return $next($request);
        }

        if (! \Illuminate\Support\Str::isUuid($branchId)) {
            return response()->json([
                'success' => false,
                'message' => 'branch_id must be a valid UUID.',
                'error_code' => 'BAD_REQUEST',
            ], 400);
        }

        $user = $request->user();
        if (! $user) {
            return $next($request);
        }

        // Staff branch is fixed by EnforceBranchBinding; accept only their own.
        if ($user->hasRole('portal_owner') || $user->hasRole('business_owner')) {
            if ($branchId !== $user->branch_id) {
                $branch = Branch::find($branchId);

                if (! $branch) {
                    return response()->json([
                        'message' => 'Branch not found',
                        'error_code' => 'NOT_FOUND',
                    ], 404);
                }

                if ($user->hasRole('portal_owner') || $branch->business_id === $user->business_id) {
                    return $next($request);
                }

                return response()->json([
                    'success' => false,
                    'message' => 'Branch does not belong to your business.',
                    'error_code' => 'FORBIDDEN',
                ], 403);
            }
        }

        return $next($request);
    }
}
