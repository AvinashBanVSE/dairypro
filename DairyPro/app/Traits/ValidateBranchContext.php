<?php

namespace App\Traits;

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
     * @param Request $request
     * @return void
     * @throws \Illuminate\Validation\ValidationException
     */
    protected function validateBranchContextRequired(Request $request): void
    {
        $branchId = $request->attributes->get('portal_branch_context');

        if (!$branchId) {
            $validator = \Illuminate\Support\Facades\Validator::make([], []);
            $validator->errors()->add('branch_context', 'Branch context required. Please select a branch before creating this resource.');
            throw new \Illuminate\Validation\ValidationException($validator);
        }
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
     * @param Request $request
     * @return string|null Branch UUID for operations, NULL for viewing all/validation error
     */
    protected function getBranchId(Request $request): ?string
    {
        $user = $request->user();
        
        // MANAGERS: Always use their assigned branch (cannot switch)
        if (!$user->hasRole('portal_owner') && !$user->hasRole('business_owner')) {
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
        if ($user->hasRole('portal_owner') && !$businessId && !$contextBranchId) {
            return null;
        }
        
        // Business Mode: Business selected, but NO branch specified
        // → Viewing all branches within the selected business
        if ($businessId && !$contextBranchId) {
            return null;
        }
        
        // PRIORITY 3: No context and no mode applicable
        // → Business Owner with no context should fail (NULL → validation error)
        // → This ensures explicit selection is required for all operations
        return null;
    }
}
