<?php

declare(strict_types=1);

namespace App\Traits;

use App\Models\Branch;
use Illuminate\Http\Request;

/**
 * Trait to validate branch context for creation actions
 *
 * Ensures that branch context (X-Branch-Context header) is present
 * before allowing creation of branch-specific resources.
 */
trait ValidateBranchContext
{
    /**
     * Validate that branch context is set
     *
     * @throws \Illuminate\Validation\ValidationException
     */
    protected function validateBranchContextRequired(Request $request): void
    {
        $branchId = $request->attributes->get('portal_branch_context');

        if (! $branchId) {
            $validator = \Illuminate\Support\Facades\Validator::make([], []);
            $validator->errors()->add('branch_context', 'Branch context required. Please select a branch before creating this resource.');
            throw new \Illuminate\Validation\ValidationException($validator);
        }
    }

    /**
     * Apply the current branch scope to a query builder.
     *
     * In Branch Mode the query is constrained to the selected branch. In Portal
     * and Business viewing modes no explicit branch filter is applied, so the
     * model's PortalOwnerContextScope (the single source of truth for tenant
     * visibility) contributes the mode-appropriate filter instead.
     *
     * Avoid calling this and adding your own `where('branch_id', ...)` — that
     * would silently collapse Business Mode to "branch_id IS NULL".
     */
    protected function withBranchScope(\Illuminate\Database\Eloquent\Builder $query, ?string $branchId): \Illuminate\Database\Eloquent\Builder
    {
        if ($branchId) {
            $query->where($query->getModel()->getTable().'.branch_id', $branchId);
        }

        return $query;
    }

    /**
     * Resolve the tenant business ID for branch-scoped write operations
     *
     * Portal owners intentionally carry no business_id on their user row
     * (see migration 2025_10_16_000007), and EnforceBusinessBinding does not
     * set portal_business_context for them — they only supply it via
     * X-Business-Context. Writing `$user->business_id` straight into a
     * NOT NULL business_id column therefore yields a 500 (SQLSTATE 23502) or
     * a NULL tenant key. The selected branch is always available in these
     * paths (either from the context header or the user's own branch), so the
     * branch's business is the authoritative tenant key.
     *
     * For business owners and branch staff this returns the user's own
     * business_id unchanged, so existing behaviour is unaffected.
     */
    protected function getBusinessId(Request $request, ?string $branchId = null): ?string
    {
        $user = $request->user();

        if (! is_null($user->business_id)) {
            return $user->business_id;
        }

        $branchId = $branchId ?? $request->attributes->get('portal_branch_context') ?? $user->branch_id;

        return Branch::find($branchId)?->business_id;
    }

    /**
     * Get branch ID based on user role and context
     *
     * FINALIZED LOGIC (Based on questionnaire responses):
     *
     * MANAGERS:
     *   - Always locked to their assigned branch (user->branch_id)
     *   - Cannot switch branches via headers
     *
     * PORTAL OWNERS & BUSINESS OWNERS:
     *   - MUST select business before branch (business context required)
     *   - X-Branch-Context header ALWAYS takes priority
     *   - NO automatic fallback to primary branch
     *   - Return NULL for "viewing modes":
     *     • Portal Mode: No business/branch selected (portal owner only)
     *     • Business Mode: Business selected, no branch
     *   - For create operations: NULL will cause validation error (explicit selection required)
     *
     * @return string|null Branch UUID for operations, NULL for viewing all/validation error
     */
    protected function getBranchId(Request $request): ?string
    {
        $user = $request->user();

        // MANAGERS: Always use their assigned branch (cannot switch)
        if (! $user->hasRole('portal_owner') && ! $user->hasRole('business_owner')) {
            return $user->branch_id;
        }

        // PORTAL OWNERS & BUSINESS OWNERS: Context-based logic
        $businessId = $request->attributes->get('portal_business_context');
        $contextBranchId = $request->attributes->get('portal_branch_context');

        // PRIORITY 1: Explicit branch selection via X-Branch-Context header
        if ($contextBranchId) {
            // Validation: Branch must belong to selected business (if business context exists)
            if ($businessId) {
                // Verify branch belongs to the selected business
                $branch = \App\Models\Branch::find($contextBranchId);
                if ($branch && $branch->business_id !== $businessId) {
                    // Invalid: Branch doesn't belong to selected business
                    // Fall through to mode system (will return NULL)
                    $contextBranchId = null;
                }
            }

            // If validation passed (or no business context to validate against)
            if ($contextBranchId) {
                return $contextBranchId;
            }
        }

        // PRIORITY 2: Mode System - Return NULL for "viewing modes"

        // Portal Mode: Portal Owner with NO business/branch context
        // → Viewing all data across all businesses/branches
        if ($user->hasRole('portal_owner') && ! $businessId && ! $contextBranchId) {
            return null;
        }

        // Business Mode: Business selected, but NO branch specified
        // → Viewing all branches within the selected business
        if ($businessId && ! $contextBranchId) {
            return null;
        }

        // PRIORITY 3: No context and no mode applicable
        // → Business Owner with no context should fail (NULL → validation error)
        // → This ensures explicit selection is required for all operations
        return null;
    }
}
