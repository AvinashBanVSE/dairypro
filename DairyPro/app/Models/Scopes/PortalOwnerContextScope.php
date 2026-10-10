<?php

namespace App\Models\Scopes;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Scope;

class PortalOwnerContextScope implements Scope
{
    /**
     * Apply the scope to a given Eloquent query builder.
     * 
     * Automatically filters queries based on portal owner's selected context
     * (business and/or branch) from request headers.
     */
    public function apply(Builder $builder, Model $model): void
    {
        // Get current request
        $request = request();
        
        if (!$request) {
            return;
        }
        
        $user = $request->user();
        
        // Only apply for authenticated portal owners
        if (!$user || !($user->hasRole('portal_owner') || $user->hasRole('business_owner'))) {
            return;
        }
        
        // Get context from request attributes (set by middleware)
        $businessId = $request->attributes->get('portal_business_context');
        $branchId = $request->attributes->get('portal_branch_context');

        if ($user->hasRole('business_owner')) {
            if (!$businessId && isset($user->business_id)) {
                $businessId = $user->business_id;
            }
            // SECURITY (audit C3): never honour a context that points to another
            // business. The middleware already locks the attribute, this is a
            // defensive second layer in case the scope runs without middleware.
            if (isset($user->business_id) && $businessId !== $user->business_id) {
                $businessId = $user->business_id;
                $branchId = null;
            }
            // DO NOT auto-set branchId for business owners
            // They must explicitly send X-Branch-Context header to enter Branch Mode
            // Without it, they stay in Business Mode (viewing all branches)
        }
        
        // CRITICAL SECURITY: Portal owners MUST have business context for business-scoped data
        // Exception: Allow access to 'businesses', 'branches', and 'users' tables for selection UI
        $exemptTables = ['businesses', 'branches', 'users'];
        
        if (in_array($model->getTable(), $exemptTables)) {
            return; // No filtering for exempt tables - allow Portal Mode for Portal Owners
        }
        
        // Models with direct business_id column
        if ($this->hasBusinessIdColumn($model)) {
            if (!$businessId) {
                // For Portal Owners: Portal Mode - show ALL data from ALL businesses
                if ($user->hasRole('portal_owner')) {
                    return; // No filtering - show all data in Portal Mode
                }
                // For other users: NO BUSINESS CONTEXT = NO DATA ACCESS
                // Throw exception instead of silent failure for better error handling
                throw new \Illuminate\Database\Eloquent\ModelNotFoundException(
                    'Business context required to access ' . $model->getTable() . '. Please select a business.'
                );
            }
            
            // Apply business context filter
            $builder->where($model->getTable() . '.business_id', $businessId);
            
            // Apply branch context filter if specified
            if ($branchId && $this->hasBranchIdColumn($model)) {
                $builder->where($model->getTable() . '.branch_id', $branchId);
            }
            return;
        }
        
        // Models with only branch_id (linked to business through branch)
        if ($this->hasBranchIdColumn($model)) {
            if (!$businessId) {
                // For Portal Owners: Portal Mode - show ALL data from ALL branches
                if ($user->hasRole('portal_owner')) {
                    return; // No filtering - show all data in Portal Mode
                }
                // For other users: NO BUSINESS CONTEXT = NO DATA ACCESS
                // Throw exception instead of silent failure
                throw new \Illuminate\Database\Eloquent\ModelNotFoundException(
                    'Business context required to access ' . $model->getTable() . '. Please select a business.'
                );
            }
            
            // MODE 3: Branch Mode - If branch is specified, filter directly by branch
            if ($branchId) {
                $builder->where($model->getTable() . '.branch_id', $branchId);
            } else {
                // MODE 2: Business Mode - If only business is specified, get all branches in that business
                // Use raw SQL with EXISTS for better compatibility with eager loading
                $tableName = $model->getTable();
                $builder->whereRaw('EXISTS (SELECT 1 FROM branches WHERE branches.id = ' . $tableName . '.branch_id AND branches.business_id = ?)', [$businessId]);
            }
        }
    }
    
    /**
     * Check if model has business_id column
     */
    protected function hasBusinessIdColumn(Model $model): bool
    {
        return in_array('business_id', $model->getFillable()) || 
               in_array('business_id', array_keys($model->getAttributes()));
    }
    
    /**
     * Check if model has branch_id column
     */
    protected function hasBranchIdColumn(Model $model): bool
    {
        return in_array('branch_id', $model->getFillable()) || 
               in_array('branch_id', array_keys($model->getAttributes()));
    }
}

