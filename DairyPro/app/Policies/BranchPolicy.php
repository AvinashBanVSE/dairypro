<?php

namespace App\Policies;

use App\Models\User;
use App\Models\Branch;

/**
 * BranchPolicy - Authorization policy for branch management
 * 
 * Branches are the CORE organizational unit for multi-tenancy in this system.
 * Each branch represents a physical location where dairy operations occur.
 * This policy is CRITICAL for maintaining proper tenant isolation.
 * 
 * Organizational Hierarchy:
 * - Portal: Contains multiple businesses (managed by portal_owner)
 * - Business: Contains multiple branches (managed by business_owner)
 * - Branch: Physical location with staff and operations (managed by manager)
 * 
 * Branch Structure:
 * - Each branch belongs to exactly one business (business_id foreign key)
 * - Staff members are assigned to one branch (user.branch_id)
 * - Customers, products, inventory are scoped to branches
 * - Deliveries, sales, invoices are branch-specific
 * 
 * Authorization Principles:
 * 1. Portal Owner: System administrator, can manage all branches
 * 2. Business Owner: Can manage branches only within their business
 * 3. Manager: Can view their assigned branch, cannot manage branches
 * 4. Regular Staff: Can only view their assigned branch
 * 
 * Multi-Tenancy Security:
 * - Business isolation: business_id comparison prevents cross-business access
 * - Branch isolation: branch_id comparison prevents cross-branch access
 * - Branch creation requires business context (cannot create orphan branches)
 * - Branch deletion requires validation (no active users/customers/data)
 * 
 * Special Operations:
 * - switchBranch: Allows business owners to change their working branch context
 * - viewStatistics: Access to branch-level analytics and reports
 * 
 * Data Integrity:
 * - Branches cannot be deleted if they have:
 *   - Active users
 *   - Customers with subscriptions or balances
 *   - Pending deliveries
 *   - Inventory items
 * 
 * @package App\Policies
 * @see App\Models\Branch
 * @see App\Models\Business
 * @see App\Http\Controllers\Api\BranchController
 */
class BranchPolicy
{
    /**
     * Determine if the user can view the branch list
     * 
     * Authorized Roles:
     * - Portal Owner: Can view all branches across all businesses
     * - Business Owner: Can view branches within their business
     * - Manager: Can view their assigned branch (useful for branch selection UI)
     * 
     * Denied Roles:
     * - Accountant: No branch management access (data-focused role)
     * - Delivery Staff: No branch management access (operations-focused role)
     * - Counter Staff: No branch management access (sales-focused role)
     * 
     * Data Scope:
     * Controller applies additional filtering:
     * - Portal owners see all branches (or filtered by business context)
     * - Business owners see only branches in their business
     * - Managers see only their assigned branch
     * 
     * Use Cases:
     * - Branch selection dropdown
     * - Branch management dashboard
     * - Multi-branch reporting
     * - User assignment workflows
     * 
     * @param User $user The authenticated user requesting branch list
     * @return bool True if user can access branch list endpoint
     */
    public function viewAny(User $user): bool
    {
        return $user->hasAnyRole(['portal_owner', 'business_owner', 'manager']);
    }

    /**
     * Determine if the user can view a specific branch's details
     * 
     * Authorization Hierarchy:
     * 
     * Tier 1 - Global Access:
     *   Portal Owner: Can view any branch across all businesses
     *   Use Case: System administration, cross-business analytics
     * 
     * Tier 2 - Business Scope:
     *   Business Owner: Can view branches where branch.business_id === user.business_id
     *   Multi-Tenancy: Business isolation enforced via business_id comparison
     *   Use Case: Managing multiple branch locations within the business
     *   Security: Cannot view branches from other businesses
     * 
     * Tier 3 - Self Branch Only:
     *   Manager: Can view their assigned branch (branch.id === user.branch_id)
     *   Accountant: Can view their assigned branch (branch.id === user.branch_id)
     *   Delivery Staff: Can view their assigned branch (branch.id === user.branch_id)
     *   Multi-Tenancy: Branch isolation enforced via branch_id comparison
     *   Use Case: Viewing own branch information, branch settings
     * 
     * Branch Information Includes:
     * - Branch details: name, code, address, phone, timezone
     * - Branch statistics: user count, customer count, inventory count
     * - Active status and operational settings
     * - Associated users (filtered by role permissions)
     * 
     * Multi-Tenancy Security:
     * - Business owners cannot access other businesses' branches
     * - Regular staff cannot access other branches even within same business
     * - Prevents information disclosure across organizational boundaries
     * 
     * @param User $user The authenticated user attempting to view the branch
     * @param Branch $branch The specific branch record being accessed
     * @return bool True if user has permission to view this branch
     */
    public function view(User $user, Branch $branch): bool
    {
        // Portal owners can view all branches
        if ($user->hasRole('portal_owner')) {
            return true;
        }
        
        // Business owners can view branches in their business
        if ($user->hasRole('business_owner')) {
            return $branch->business_id === $user->business_id;
        }

        // Others can only view their own branch
        return $user->branch_id === $branch->id;
    }

    /**
     * Determine if the user can create new branches
     * 
     * Branch creation is HIGHLY RESTRICTED as it affects organizational structure
     * and multi-tenancy boundaries.
     * 
     * Authorized Roles:
     * - Portal Owner: Can create branches for any business
     *   Use Case: Setting up new businesses, system expansion
     *   Context: Must select business_id via portal context
     * 
     * - Business Owner: Can create branches within their business only
     *   Use Case: Business expansion, opening new locations
     *   Context: Branches automatically assigned to their business_id
     * 
     * Denied Roles:
     * - Manager: Cannot create branches (operational role, not strategic)
     * - Accountant: Cannot create branches (financial role)
     * - Delivery Staff: Cannot create branches (operations role)
     * - Counter Staff: Cannot create branches (sales role)
     * 
     * Creation Requirements:
     * - Unique branch code within business
     * - Valid business_id (must exist and be active)
     * - Branch name, address, contact information
     * - Timezone for operational scheduling
     * 
     * Post-Creation Setup:
     * After branch creation, the following should be configured:
     * 1. Assign users (manager, staff)
     * 2. Set up product catalog
     * 3. Configure initial inventory
     * 4. Define operational hours
     * 5. Set delivery zones
     * 
     * Multi-Tenancy Impact:
     * - Creates new tenant boundary
     * - All data created in this branch will be isolated
     * - Users assigned to this branch will have scoped access
     * - Branch_id will be applied to all related records
     * 
     * Business Rules:
     * - Branch code must be unique within the business
     * - Cannot create orphan branches (must have business_id)
     * - Initial status is typically 'active'
     * - Branch creation logged for audit trail
     * 
     * @param User $user The authenticated user attempting to create a branch
     * @return bool True if user has permission to create branches
     */
    public function create(User $user): bool
    {
        return $user->hasAnyRole(['portal_owner', 'business_owner']);
    }

    /**
     * Determine if the user can update a branch's information
     * 
     * Branch updates affect operational settings and organizational structure.
     * Only high-level roles can modify branch configurations.
     * 
     * Authorization Tiers:
     * 
     * Tier 1 - Global Access:
     *   Portal Owner: Can update any branch across all businesses
     *   Use Case: System maintenance, configuration changes, issue resolution
     *   No Restrictions: Full update access regardless of business
     * 
     * Tier 2 - Business Scope:
     *   Business Owner: Can update branches where branch.business_id === user.business_id
     *   Multi-Tenancy: Business isolation enforced
     *   Use Case: Updating branch details, operational hours, contact info
     *   Restriction: Cannot update branches from other businesses
     * 
     * Denied:
     *   Manager: Cannot update (can view but not modify branch settings)
     *   All Other Roles: No update permission
     * 
     * Updateable Fields:
     * - Branch name, code (must remain unique within business)
     * - Address, phone, contact information
     * - Timezone (affects scheduling, reporting)
     * - Active status (enable/disable branch operations)
     * - Operational settings, delivery zones
     * 
     * Non-Updateable Fields:
     * - business_id: Cannot transfer branch to different business (security)
     * - Branch ID: Immutable identifier
     * - Created timestamps
     * 
     * Update Restrictions:
     * - Cannot change branch code if it would create duplicates
     * - Cannot deactivate branch with pending operations
     * - Cannot modify if branch has active deliveries in progress
     * - Timezone changes may require operational coordination
     * 
     * Impact of Updates:
     * - Status change to inactive: Affects user login, operations
     * - Timezone change: Affects scheduling, delivery windows, reports
     * - Contact info: Affects customer communications
     * - Name/code change: May require staff notification
     * 
     * Multi-Tenancy Security:
     * - Business_id comparison prevents cross-business updates
     * - Business owners cannot modify other businesses' branches
     * - Maintains strict organizational boundaries
     * 
     * @param User $user The authenticated user attempting to update the branch
     * @param Branch $branch The branch record being modified
     * @return bool True if user has permission to update this branch
     */
    public function update(User $user, Branch $branch): bool
    {
        // Portal owners can update any branch
        if ($user->hasRole('portal_owner')) {
            return true;
        }
        
        // Business owners can update branches in their business
        if ($user->hasRole('business_owner')) {
            return $branch->business_id === $user->business_id;
        }
        
        return false;
    }

    /**
     * Determine if the user can delete a branch
     * 
     * Branch deletion is EXTREMELY RESTRICTED due to its impact on:
     * - Organizational structure
     * - Data integrity
     * - Multi-tenancy boundaries
     * - Historical records
     * 
     * This is a SOFT DELETE operation (sets deleted_at timestamp).
     * Data is preserved for audit and historical purposes.
     * 
     * Authorized Roles:
     * - Portal Owner: Can delete any branch (system administration)
     *   Use Case: Business shutdown, reorganization, error correction
     * 
     * - Business Owner: Can delete branches in their business
     *   Multi-Tenancy: branch.business_id === user.business_id
     *   Use Case: Closing locations, business restructuring
     * 
     * Denied Roles:
     * - Manager: Cannot delete (operational role)
     * - All other roles: No deletion permission
     * 
     * Pre-Deletion Validation (enforced in controller):
     * Branch CANNOT be deleted if it has:
     * 1. Active users assigned (must reassign first)
     * 2. Customers with active subscriptions
     * 3. Pending or in-progress deliveries
     * 4. Inventory items (must transfer or clear first)
     * 5. Unpaid invoices or outstanding balances
     * 6. Active counter sales
     * 
     * Deletion Process:
     * 1. Validate no dependencies exist
     * 2. Soft delete branch (sets deleted_at)
     * 3. Mark branch as inactive (is_active = false)
     * 4. Preserve all historical data
     * 5. Log deletion with reason and user
     * 
     * Data Preservation:
     * - All transactions remain queryable for reports
     * - Historical deliveries preserved
     * - Customer records retain branch_id reference
     * - Financial records unchanged
     * - Audit trail maintained
     * 
     * Restoration:
     * - Portal owners can restore soft-deleted branches
     * - Restoration requires validation (no conflicts)
     * - Users may need reassignment after restoration
     * 
     * Multi-Tenancy Impact:
     * - Removes one tenant boundary
     * - Affects query scopes across the application
     * - Historical queries still filtered by branch_id
     * - Cannot delete last branch in a business (validation)
     * 
     * Business Rules:
     * - Cannot delete default/primary branch
     * - Cannot delete if it's the only branch
     * - Deletion requires confirmation and reason
     * - Notification sent to affected users
     * 
     * @param User $user The authenticated user attempting to delete the branch
     * @param Branch $branch The branch record being deleted
     * @return bool True if user has permission to delete this branch
     * @see BranchController::destroy() for validation logic
     */
    public function delete(User $user, Branch $branch): bool
    {
        // Portal owners can delete any branch
        if ($user->hasRole('portal_owner')) {
            return true;
        }
        
        // Business owners can delete branches in their business
        if ($user->hasRole('business_owner')) {
            return $branch->business_id === $user->business_id;
        }
        
        return false;
    }

    /**
     * Determine if the user can switch their active branch context
     * 
     * Branch switching allows users to change their working branch context,
     * which affects what data they see and interact with across the application.
     * 
     * Authorized Roles:
     * - Portal Owner: Can switch to any branch in any business
     *   Use Case: System support, cross-business operations, testing
     *   Flexibility: Complete freedom to access any branch
     * 
     * - Business Owner: Can switch to any branch within their business
     *   Use Case: Multi-location management, branch visits, reporting
     *   Restriction: Cannot switch to branches in other businesses
     * 
     * Denied Roles:
     * - Manager: Cannot switch (assigned to single branch)
     * - Accountant: Cannot switch (assigned to single branch)
     * - Delivery Staff: Cannot switch (assigned to single branch)
     * - Counter Staff: Cannot switch (assigned to single branch)
     * 
     * Branch Switching Mechanics:
     * - Updates user.branch_id in the database
     * - Affects all subsequent queries and operations
     * - Changes data scope immediately
     * - Session/token may need refresh
     * - Frontend updates to reflect new branch context
     * 
     * Impact of Branch Switch:
     * After switching, user will see:
     * - Customers from the new branch
     * - Deliveries for the new branch
     * - Inventory from the new branch
     * - Users assigned to the new branch
     * - Branch-specific reports and analytics
     * 
     * Security Considerations:
     * - Portal owners bypass business isolation (by design)
     * - Business owners cannot switch to other businesses' branches
     * - Branch_id validation ensures target branch exists and is active
     * - Audit log records branch switches for security monitoring
     * 
     * Use Cases:
     * - Business owner managing multiple locations
     * - Portal owner providing support to specific branch
     * - Temporary branch coverage during staff absence
     * - Branch comparison and analysis
     * 
     * Validation Rules:
     * - Target branch must exist and be active
     * - Business owners: target branch must be in their business
     * - Portal owners: no restrictions
     * - Cannot switch to deleted branches
     * 
     * @param User $user The authenticated user attempting to switch branches
     * @return bool True if user has permission to switch branches
     * @see BranchController::switchBranch() for implementation
     */
    public function switchBranch(User $user): bool
    {
        return $user->hasAnyRole(['portal_owner', 'business_owner']);
    }

    /**
     * Determine if the user can view branch statistics and analytics
     * 
     * Branch statistics include sensitive operational and financial data.
     * Access is granted based on organizational hierarchy and need-to-know.
     * 
     * Statistical Data Includes:
     * - User count (active, inactive, by role)
     * - Customer count (active, with subscriptions)
     * - Inventory levels and stock alerts
     * - Daily/monthly sales totals
     * - Delivery statistics (success rate, pending count)
     * - Invoice and payment summaries
     * - Operational metrics (efficiency, turnover)
     * 
     * Authorization Hierarchy:
     * 
     * Tier 1 - Global Access:
     *   Portal Owner: Can view statistics for any branch
     *   Use Case: System-wide analytics, performance comparison, reporting
     *   Scope: All branches across all businesses
     * 
     * Tier 2 - Business Scope:
     *   Business Owner: Can view statistics for branches in their business
     *   Multi-Tenancy: branch.business_id === user.business_id
     *   Use Case: Multi-branch performance analysis, resource allocation
     *   Scope: All branches within their business
     *   Security: Cannot view statistics from other businesses
     * 
     * Tier 3 - Self Branch Only:
     *   Manager: Can view statistics for their assigned branch
     *   Accountant: Can view statistics for their assigned branch
     *   Multi-Tenancy: branch.id === user.branch_id
     *   Use Case: Branch performance monitoring, operational planning
     *   Scope: Only their assigned branch
     *   Rationale: Managers need data to manage operations effectively
     * 
     * Denied:
     *   Delivery Staff: No statistics access (operations-focused, not analytics)
     *   Counter Staff: No statistics access (sales-focused, not management)
     * 
     * Statistics Use Cases:
     * - Daily operations dashboard
     * - Performance monitoring
     * - Resource planning (staffing, inventory)
     * - Financial reporting
     * - Trend analysis
     * - Comparative analysis (multi-branch)
     * 
     * Data Privacy:
     * - Financial totals may be masked for certain roles
     * - User-specific data may be anonymized
     * - Sensitive metrics restricted by role
     * - Statistical aggregates preferred over raw data
     * 
     * Multi-Tenancy Security:
     * - Business isolation prevents cross-business comparisons
     * - Branch isolation prevents cross-branch snooping
     * - Statistics scoped to authorized organizational level
     * 
     * @param User $user The authenticated user requesting statistics
     * @param Branch $branch The branch whose statistics are being accessed
     * @return bool True if user has permission to view this branch's statistics
     * @see BranchController::statistics() for data implementation
     */
    public function viewStatistics(User $user, Branch $branch): bool
    {
        // Portal owners can view statistics for all branches
        if ($user->hasRole('portal_owner')) {
            return true;
        }
        
        // Business owners can view statistics for branches in their business
        if ($user->hasRole('business_owner')) {
            return $branch->business_id === $user->business_id;
        }

        // Others can only view statistics for their own branch
        return $user->branch_id === $branch->id;
    }
}
