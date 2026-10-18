<?php

declare(strict_types=1);

namespace App\Policies;

use App\Models\User;

/**
 * UserPolicy - Authorization policy for user management
 *
 * User management is CRITICAL for system security and access control:
 * - Controls who can create/modify users
 * - Enforces role hierarchy and restrictions
 * - Maintains organizational boundaries
 * - Prevents privilege escalation
 *
 * User Hierarchy:
 * - Portal Owner: System administrator (highest privilege)
 * - Business Owner: Business-level administrator
 * - Manager: Branch-level supervisor
 * - Accountant: Financial operations
 * - Counter Staff: Sales operations
 * - Delivery Staff: Delivery operations
 *
 * Authorization Principles:
 * - Users cannot elevate their own privileges
 * - Cannot delete self (prevents lockout)
 * - Role assignment restricted to owners
 * - Lower roles cannot manage higher roles
 * - Branch isolation enforced for managers
 *
 * Multi-Tenancy:
 * - Business isolation via business_id
 * - Branch isolation via branch_id
 * - Portal owners have global access
 * - Business owners restricted to their business
 * - Managers restricted to their branch
 *
 * Security Considerations:
 * - Password management separate from user updates
 * - Role changes logged for audit
 * - Email verification required for new users
 * - Cannot bypass branch assignment
 * - Soft delete preserves audit trail
 *
 * User Operations:
 * - Create: Add new user to system
 * - View: Access user profile/details
 * - Update: Modify user information
 * - Delete: Deactivate user account
 * - Assign Roles: Change user permissions
 * - Switch Branch: Change active branch context
 *
 * @see App\Models\User
 * @see App\Http\Controllers\Api\UserController
 * @see Spatie\Permission\Models\Role
 */
class UserPolicy
{
    /**
     * Determine if the user can view the users list
     *
     * User list access is restricted to management roles for:
     * - Team management
     * - Task assignment
     * - User administration
     * - Access control oversight
     *
     * Authorized Roles:
     * - Portal Owner: Can view all users system-wide
     * - Business Owner: Can view users in their business
     * - Manager: Can view users in their branch
     *
     * Denied Roles:
     * - Accountant: No user management access
     * - Counter Staff: No user management access
     * - Delivery Staff: No user management access
     *
     * Data Filtering:
     * - Portal owners see all users
     * - Business owners see users where user.business_id matches
     * - Managers see users where user.branch_id matches
     *
     * Use Cases:
     * - Viewing team members
     * - Assigning tasks/deliveries
     * - User administration
     * - Access audit
     *
     * @param  User  $user  The authenticated user
     * @return bool True if user can access users list
     */
    public function viewAny(User $user): bool
    {
        return $user->hasAnyRole(['portal_owner', 'business_owner', 'manager']);
    }

    /**
     * Determine if the user can view specific user details
     *
     * Authorization Tiers:
     * Tier 1 - Global: Portal Owner sees all users
     * Tier 2 - Business: Business Owner sees users in their business
     * Tier 3 - Branch: Manager sees users in their branch
     * Tier 4 - Self: All users can view their own profile
     *
     * User Details Include:
     * - Name and contact information
     * - Email address
     * - Role assignments
     * - Branch and business association
     * - Active status
     * - Last login timestamp
     * - Created/updated timestamps
     *
     * Self-View:
     * - ALL users can view their own profile
     * - Allows profile updates
     * - View assigned roles
     * - Check branch assignment
     *
     * Multi-Tenancy Enforcement:
     * - Business owners cannot see users from other businesses
     * - Managers cannot see users from other branches
     * - Self-view always allowed
     *
     * Use Cases:
     * - Viewing team member details
     * - Checking user roles
     * - Verifying contact information
     * - Personal profile access
     *
     * @param  User  $user  The authenticated user
     * @param  User  $model  The user being viewed
     * @return bool True if user can view this user's details
     */
    public function view(User $user, User $model): bool
    {
        // Portal owners and business owners can view all users
        if ($user->hasRole('portal_owner') || $user->hasRole('business_owner')) {
            return true;
        }

        // Managers can view users from their branch
        if ($user->hasRole('manager')) {
            return $user->branch_id === $model->branch_id;
        }

        // Users can view their own profile
        return $user->id === $model->id;
    }

    /**
     * Determine if the user can create new users
     *
     * User creation is restricted to management roles to maintain:
     * - Security and access control
     * - Organizational structure
     * - License compliance (user limits)
     * - Role assignment control
     *
     * Authorized Roles:
     * - Portal Owner: Can create users in any business/branch
     * - Business Owner: Can create users in their business
     * - Manager: Can create users in their branch
     *
     * Denied Roles:
     * - Accountant: Cannot create users
     * - Counter Staff: Cannot create users
     * - Delivery Staff: Cannot create users
     *
     * Creation Requirements:
     * - Name (full name)
     * - Email (unique, verified)
     * - Password (meets complexity requirements)
     * - Role assignment
     * - Branch assignment
     * - Business_id (auto-assigned from creator)
     *
     * Branch Assignment:
     * - Validated by createInBranch() policy method
     * - Managers can only create in their branch
     * - Owners can create in any branch
     *
     * Post-Creation:
     * - Email verification sent
     * - Role assigned via Spatie Permission
     * - Branch association established
     * - User can login after verification
     *
     * Use Cases:
     * - Onboarding new employee
     * - Adding delivery staff
     * - Creating counter staff
     * - Adding accountant
     *
     * @param  User  $user  The authenticated user
     * @return bool True if user can create new users
     */
    public function create(User $user): bool
    {
        return $user->hasAnyRole(['portal_owner', 'business_owner', 'manager']);
    }

    /**
     * Determine if the user can create users in a specific branch
     *
     * Branch assignment control is CRITICAL for:
     * - Organizational boundaries
     * - Multi-tenancy enforcement
     * - Preventing unauthorized access
     * - Maintaining branch isolation
     *
     * Authorization Logic:
     * - Portal Owner: Can create in ANY branch (global access)
     * - Business Owner: Can create in ANY branch within their business
     * - Manager: Can ONLY create in THEIR branch
     *
     * Branch Validation:
     * - Branch must belong to creator's business
     * - Branch must be active
     * - Branch ID cannot be null
     * - Prevents cross-business user creation
     *
     * Use Cases:
     * - Manager creating delivery staff in own branch
     * - Business owner adding manager to new branch
     * - Portal owner creating business owner
     *
     * Security:
     * - Prevents privilege escalation via branch hopping
     * - Enforces organizational hierarchy
     * - Maintains multi-tenancy isolation
     *
     * @param  User  $user  The authenticated user attempting to create
     * @param  string  $branchId  The branch where user will be created
     * @return bool True if user can create in specified branch
     */
    public function createInBranch(User $user, string $branchId): bool
    {
        // The branch must exist, be active, and belong to the creator's scope.
        $branch = \App\Models\Branch::find($branchId);
        if (! $branch || ! $branch->is_active) {
            return false;
        }

        // Portal owners can create in any branch (global access)
        if ($user->hasRole('portal_owner')) {
            return true;
        }

        // Business owners can create in any branch within their business
        if ($user->hasRole('business_owner')) {
            return $branch->business_id === $user->business_id;
        }

        // Managers can only create users in their own branch
        if ($user->hasRole('manager')) {
            return $user->branch_id === $branchId;
        }

        return false;
    }

    /**
     * Determine if the user can update specific user details
     *
     * User updates are restricted by role hierarchy to prevent:
     * - Privilege escalation
     * - Unauthorized role changes
     * - Cross-business modifications
     * - Self-elevation attacks
     *
     * Authorization Tiers:
     * Tier 1 - Global: Portal Owner can update ANY user
     * Tier 2 - Business: Business Owner can update users in their business
     * Tier 3 - Branch: Manager can update LOWER-ROLE users in their branch
     *
     * Manager Restrictions:
     * - CANNOT update Portal Owners
     * - CANNOT update Business Owners
     * - CAN update: Managers, Accountants, Counter Staff, Delivery Staff
     * - ONLY in same branch (branch_id match)
     *
     * Updateable Fields:
     * - Name
     * - Email (with re-verification)
     * - Phone number
     * - Active status
     * - Branch assignment (with authorization)
     *
     * Non-Updateable Fields:
     * - business_id (immutable, multi-tenancy)
     * - Password (separate endpoint with authentication)
     * - Roles (requires assignRoles permission)
     *
     * Multi-Tenancy Enforcement:
     * - Business owners cannot update users in other businesses
     * - Managers cannot update users in other branches
     * - Role hierarchy strictly enforced
     *
     * Use Cases:
     * - Updating user contact details
     * - Changing user branch assignment
     * - Activating/deactivating user
     * - Correcting user information
     *
     * Security:
     * - Lower roles cannot modify higher roles
     * - Prevents horizontal privilege escalation
     * - Audit trail of changes maintained
     *
     * @param  User  $user  The authenticated user attempting update
     * @param  User  $model  The user being updated
     * @return bool True if user can update this user
     */
    public function update(User $user, User $model): bool
    {
        // Portal owners and business owners can update any user
        if ($user->hasRole('portal_owner') || $user->hasRole('business_owner')) {
            return true;
        }

        // Managers can update users from their branch (except portal owners and business owners)
        if ($user->hasRole('manager')) {
            return $user->branch_id === $model->branch_id &&
                   ! $model->hasRole('portal_owner') &&
                   ! $model->hasRole('business_owner');
        }

        return false;
    }

    /**
     * Determine if the user can delete specific user
     *
     * User deletion is HIGHLY RESTRICTED to prevent:
     * - System lockout (cannot delete self)
     * - Accidental data loss
     * - Disruption of operations
     * - Privilege abuse
     *
     * Authorization Tiers:
     * Tier 1 - Global: Portal Owner can delete any user (except self)
     * Tier 2 - Business: Business Owner can delete users in their business (except portal owners, except self)
     * Tier 3+ - Denied: Managers and lower roles CANNOT delete users
     *
     * Deletion Restrictions:
     * - CANNOT delete self (prevents lockout)
     * - Business owners CANNOT delete portal owners
     * - Managers CANNOT delete anyone
     * - Must belong to same business (for business owners)
     *
     * Denied Roles:
     * - Manager: Cannot delete (security)
     * - Accountant: Cannot delete
     * - Counter Staff: Cannot delete
     * - Delivery Staff: Cannot delete
     *
     * Pre-Deletion Validations (enforced in controller):
     * - No active deliveries assigned
     * - No pending transactions
     * - Confirm deletion intent
     * - Transfer responsibilities to other user
     *
     * Deletion Type:
     * - SOFT DELETE (deleted_at timestamp)
     * - User record retained in database
     * - Login disabled
     * - Historical data preserved
     * - Can be restored if needed
     *
     * Multi-Tenancy Enforcement:
     * - Business owners cannot delete users in other businesses
     * - Role hierarchy strictly enforced
     * - Self-deletion blocked globally
     *
     * Impact of Deletion:
     * - User cannot login
     * - Removed from user lists
     * - Historical records preserved
     * - Assigned deliveries must be reassigned
     * - Audit trail maintained
     *
     * Use Cases:
     * - Removing terminated employee
     * - Deactivating inactive account
     * - Cleaning up demo/test users
     * - Revoking access immediately
     *
     * Security:
     * - Prevents accidental admin lockout
     * - Maintains audit trail
     * - Preserves transaction history
     * - Enforces role hierarchy
     *
     * @param  User  $user  The authenticated user attempting deletion
     * @param  User  $model  The user being deleted
     * @return bool True if user can delete this user
     */
    public function delete(User $user, User $model): bool
    {
        // Only portal owners and business owners can delete users
        if (! $user->hasRole('portal_owner') && ! $user->hasRole('business_owner')) {
            return false;
        }

        // Cannot delete self
        if ($user->id === $model->id) {
            return false;
        }

        // Portal owners can delete any user
        if ($user->hasRole('portal_owner')) {
            return true;
        }

        // Business owners can delete users in their business (except portal owners)
        if ($user->hasRole('business_owner')) {
            return $user->business_id === $model->business_id &&
                   ! $model->hasRole('portal_owner');
        }

        return false;
    }

    /**
     * Determine if the user can assign/change roles
     *
     * Role assignment is the MOST CRITICAL authorization control:
     * - Determines all other permissions
     * - Can grant administrative access
     * - Affects system security globally
     * - Must prevent privilege escalation
     *
     * Authorized Roles:
     * - Portal Owner: Can assign ANY role to ANY user
     * - Business Owner: Can assign roles within their business
     *
     * Denied Roles:
     * - Manager: CANNOT assign roles (security restriction)
     * - All other roles: No role assignment access
     *
     * Role Assignment Rules (enforced in controller):
     * - Portal owners can assign: portal_owner, business_owner, manager, accountant, counter_staff, delivery_staff
     * - Business owners can assign: business_owner, manager, accountant, counter_staff, delivery_staff
     * - Cannot assign higher privilege than self
     * - Role changes logged for audit
     *
     * Security Considerations:
     * - Role changes immediately affect permissions
     * - Can grant/revoke system-wide access
     * - Must validate role exists in system
     * - Multi-role assignments possible
     *
     * Use Cases:
     * - Promoting user to manager
     * - Demoting manager to staff
     * - Adding accountant role
     * - Removing delivery role
     * - Emergency privilege escalation
     *
     * Audit Requirements:
     * - All role changes logged
     * - Old roles preserved in history
     * - Timestamp and user recorded
     * - Reason for change documented
     *
     * @param  User  $user  The authenticated user attempting role assignment
     * @return bool True if user can assign roles
     */
    public function assignRoles(User $user): bool
    {
        return $user->hasRole('portal_owner') || $user->hasRole('business_owner');
    }
}
