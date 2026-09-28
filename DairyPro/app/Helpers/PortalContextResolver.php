<?php

namespace App\Helpers;

use Illuminate\Http\Request;
use App\Models\User;
use App\Models\Branch;
use App\Models\Business;

/**
 * Portal Context Resolver
 * 
 * Resolves business and branch context for multi-tenant operations.
 * Implements the strategy defined in docs/PORTAL_CONTEXT_STRATEGY.md
 * 
 * @package App\Helpers
 */
class PortalContextResolver
{
    protected Request $request;
    protected User $user;
    protected ?string $businessContext = null;
    protected ?string $branchContext = null;
    protected bool $resolved = false;

    /**
     * Resources that strictly require branch context
     */
    protected const BRANCH_REQUIRED_RESOURCES = [
        'inventory',
        'deliveries',
        'purchase_orders',
        'counter_sales',
        'goods_receipts',
        'stock_movements',
    ];

    public function __construct(Request $request)
    {
        $this->request = $request;
        $this->user = $request->user();
    }

    /**
     * Resolve and return the business ID
     * 
     * Priority:
     * 1. X-Business-Context header (for portal/business owners)
     * 2. user.business_id (for regular users)
     * 3. null (Portal Mode)
     */
    public function resolveBusinessId(): ?string
    {
        if (!$this->resolved) {
            $this->resolve();
        }

        return $this->businessContext;
    }

    /**
     * Resolve and return the branch ID
     * 
     * Priority:
     * 1. X-Branch-Context header (for portal/business owners)
     * 2. user.branch_id (for regular users)
     * 3. null (no branch context)
     */
    public function resolveBranchId(): ?string
    {
        if (!$this->resolved) {
            $this->resolve();
        }

        return $this->branchContext;
    }

    /**
     * Get the current operating mode
     * 
     * @return string 'portal' | 'business' | 'branch'
     */
    public function getMode(): string
    {
        if (!$this->resolved) {
            $this->resolve();
        }

        if ($this->branchContext) {
            return 'branch';
        }

        if ($this->businessContext) {
            return 'business';
        }

        return 'portal';
    }

    /**
     * Check if user is in Portal Mode
     */
    public function isPortalMode(): bool
    {
        return $this->getMode() === 'portal';
    }

    /**
     * Check if user is in Business Mode
     */
    public function isBusinessMode(): bool
    {
        return $this->getMode() === 'business';
    }

    /**
     * Check if user is in Branch Mode
     */
    public function isBranchMode(): bool
    {
        return $this->getMode() === 'branch';
    }

    /**
     * Check if any context is set (business or branch)
     */
    public function hasAnyContext(): bool
    {
        if (!$this->resolved) {
            $this->resolve();
        }

        return $this->businessContext !== null || $this->branchContext !== null;
    }

    /**
     * Check if business context is set
     */
    public function hasBusinessContext(): bool
    {
        if (!$this->resolved) {
            $this->resolve();
        }

        return $this->businessContext !== null;
    }

    /**
     * Check if branch context is set
     */
    public function hasBranchContext(): bool
    {
        if (!$this->resolved) {
            $this->resolve();
        }

        return $this->branchContext !== null;
    }

    /**
     * Check if a resource requires branch context
     * 
     * @param string $resource Resource name (e.g., 'inventory', 'deliveries')
     * @return bool
     */
    public function requiresContext(string $resource): bool
    {
        return in_array(strtolower($resource), self::BRANCH_REQUIRED_RESOURCES);
    }

    /**
     * Check if user can access the specified business
     * 
     * @param string $businessId
     * @return bool
     */
    public function canAccessBusiness(string $businessId): bool
    {
        // Portal owners can access any business
        if ($this->user->hasRole('portal_owner')) {
            return true;
        }

        // Business owners can only access their own business
        if ($this->user->hasRole('business_owner')) {
            return $this->user->business_id === $businessId;
        }

        // Regular users can only access their own business
        return $this->user->business_id === $businessId;
    }

    /**
     * Check if user can access the specified branch
     * 
     * @param string $branchId
     * @return bool
     */
    public function canAccessBranch(string $branchId): bool
    {
        // Portal owners can access any branch
        if ($this->user->hasRole('portal_owner')) {
            return true;
        }

        // Business owners can access any branch in their business
        if ($this->user->hasRole('business_owner')) {
            $branch = Branch::find($branchId);
            return $branch && $branch->business_id === $this->user->business_id;
        }

        // Regular users can only access their assigned branch
        return $this->user->branch_id === $branchId;
    }

    /**
     * Validate and enforce branch context requirement
     * 
     * Throws exception if branch context is required but missing
     * 
     * @param string $resource Resource name
     * @throws \Exception
     */
    public function enforceBranchContext(string $resource): void
    {
        if ($this->requiresContext($resource) && !$this->hasBranchContext()) {
            throw new \Exception(
                "Branch context required for {$resource} operations. " .
                "Please select a branch before performing this action.",
                400
            );
        }
    }

    /**
     * Get filter conditions for querying based on current context
     * 
     * Returns an array of query conditions
     * 
     * @return array
     */
    public function getQueryFilters(): array
    {
        if (!$this->resolved) {
            $this->resolve();
        }

        $filters = [];

        if ($this->branchContext) {
            $filters['branch_id'] = $this->branchContext;
        } elseif ($this->businessContext) {
            $filters['business_id'] = $this->businessContext;
        }

        return $filters;
    }

    /**
     * Get branches accessible in current context
     * 
     * @return \Illuminate\Support\Collection
     */
    public function getAccessibleBranches(): \Illuminate\Support\Collection
    {
        if ($this->branchContext) {
            // Branch Mode: Single branch
            return Branch::where('id', $this->branchContext)->get();
        }

        if ($this->businessContext) {
            // Business Mode: All branches in business
            return Branch::where('business_id', $this->businessContext)->get();
        }

        if ($this->user->hasRole('portal_owner')) {
            // Portal Mode: All branches
            return Branch::all();
        }

        // Fallback: User's assigned branch
        return Branch::where('id', $this->user->branch_id)->get();
    }

    /**
     * Perform context resolution
     */
    protected function resolve(): void
    {
        // For portal owners and business owners, check headers first
        if ($this->user->hasRole('portal_owner') || $this->user->hasRole('business_owner')) {
            // Branch context takes precedence
            $this->branchContext = $this->request->attributes->get('portal_branch_context');
            
            // Business context
            if (!$this->branchContext) {
                $this->businessContext = $this->request->attributes->get('portal_business_context');
            } else {
                // If branch is set, also resolve its business
                $branch = Branch::find($this->branchContext);
                if ($branch) {
                    $this->businessContext = $branch->business_id;
                }
            }
        } else {
            // Regular users use their assigned business and branch
            $this->businessContext = $this->user->business_id;
            $this->branchContext = $this->user->branch_id;
        }

        $this->resolved = true;
    }

    /**
     * Create a context-aware query builder
     * 
     * @param string $model Model class name
     * @return \Illuminate\Database\Eloquent\Builder
     */
    public function scopeQuery(string $model): \Illuminate\Database\Eloquent\Builder
    {
        $query = $model::query();

        foreach ($this->getQueryFilters() as $column => $value) {
            $query->where($column, $value);
        }

        return $query;
    }
}
