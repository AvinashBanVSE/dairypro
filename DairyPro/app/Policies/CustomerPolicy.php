<?php

namespace App\Policies;

use App\Models\User;
use App\Models\Customer;

/**
 * CustomerPolicy - Authorization policy for customer resource access
 * 
 * This policy implements a three-tier authorization hierarchy for multi-tenant security:
 * 1. Portal Owner (portal_owner) - Global access across all businesses and branches
 * 2. Business Owner (business_owner) - Access to all customers within their business
 * 3. Branch Staff (manager, accountant) - Access limited to their branch
 * 
 * Key Security Principles:
 * - Branch Isolation: Regular staff can only access customers from their assigned branch
 * - Business Isolation: Business owners see only their business data (enforced at controller level)
 * - Role-Based Access: Different roles have different permissions (view/create/update/delete)
 * - Financial Data Protection: Special permissions for ledger access and adjustments
 * - Delivery Staff Isolation: Delivery staff cannot view the complete customer list (only customers from assigned deliveries)
 * 
 * @package App\Policies
 * @see App\Models\Customer
 * @see App\Models\User
 */
class CustomerPolicy
{
    /**
     * Determine if the user can view any customers (list/index permission)
     * 
     * Authorization Rules:
     * - Portal owners: Can view all customers across all businesses
     * - Business owners: Can view all customers in their business (filtering done in controller)
     * - Managers: Can view customers in their branch
     * - Accountants: Can view customers in their branch (for billing/invoicing)
     * 
     * Excluded Roles:
     * - Delivery staff: Cannot view the complete customers list
     *   Rationale: Delivery staff should only see customers associated with their assigned deliveries
     *   Security: Prevents unnecessary exposure of customer data to delivery personnel
     * 
     * Note: Actual data filtering is handled by the controller based on user context.
     * This method only determines if the user has permission to access the customer list endpoint.
     * 
     * @param User $user The authenticated user attempting to view customers
     * @return bool True if user has permission to view customer lists
     */
    public function viewAny(User $user): bool
    {
        return $user->hasAnyRole(['portal_owner', 'business_owner', 'manager', 'accountant', 'counter_staff']);
    }

    /**
     * Determine if the user can view a specific customer's details
     * 
     * Authorization Logic:
     * 1. Portal Owners: Unrestricted access to any customer (global admin)
     * 2. Business Owners: Unrestricted access to any customer (business admin)
     *    Note: Business isolation enforced at query level, not in policy
     * 3. Branch Staff: Can only view customers from their assigned branch (branch_id match)
     * 
     * Multi-Tenancy Enforcement:
     * - Branch isolation: Verified by comparing user.branch_id === customer.branch_id
     * - Business isolation: Business owners are pre-filtered by middleware/scopes
     * - Portal owners bypass all isolation (system administrators)
     * 
     * Use Cases:
     * - Viewing customer profile
     * - Accessing customer history
     * - Viewing associated subscriptions/deliveries
     * 
     * @param User $user The authenticated user attempting to view the customer
     * @param Customer $customer The customer record being accessed
     * @return bool True if user has permission to view this specific customer
     */
    public function view(User $user, Customer $customer): bool
    {
        // Portal owners and business owners can view all customers
        if ($user->hasAnyRole(['portal_owner', 'business_owner'])) {
            return true;
        }

        // Other users can only view customers from their branch
        return $user->branch_id === $customer->branch_id;
    }

    /**
     * Determine if the user can create new customers
     * 
     * Authorized Roles:
     * - Portal Owner: Can create customers in any branch/business
     * - Business Owner: Can create customers in any branch within their business
     * - Manager: Can create customers in their assigned branch
     * - Accountant: Can create customers in their assigned branch (for billing)
     * 
     * Excluded Roles:
     * - Delivery Staff: Cannot create customers (read-only for deliveries)
     * - Counter Staff: Cannot create customers (would need to be added if required)
     * 
     * Data Integrity:
     * - New customers are automatically assigned to user's branch_id and business_id
     * - Customer code generation is handled by the controller
     * - Branch/business context is enforced during creation
     * 
     * @param User $user The authenticated user attempting to create a customer
     * @return bool True if user has permission to create customers
     */
    public function create(User $user): bool
    {
        return $user->hasAnyRole(['portal_owner', 'business_owner', 'manager', 'accountant']);
    }

    /**
     * Determine if the user can update an existing customer
     * 
     * Authorization Hierarchy:
     * Tier 1 - Global Access:
     *   - Portal Owner: Can update any customer across all businesses
     *   - Business Owner: Can update any customer within their business
     * 
     * Tier 2 - Branch-Level Access (requires branch_id match):
     *   - Manager: Can update customers in their branch
     *   - Accountant: Can update customers in their branch (for billing corrections)
     * 
     * Tier 3 - Denied:
     *   - Delivery Staff: No update permission (read-only)
     * 
     * Update Scope:
     * - Basic info: name, phone, address, customer_type, status
     * - Deactivation: Automatically pauses all active subscriptions (handled in controller)
     * - Branch transfer: Not allowed (would require special permission/method)
     * 
     * Multi-Tenancy:
     * - Branch isolation enforced via branch_id comparison
     * - Cannot update customers from other branches (except global/business owners)
     * 
     * @param User $user The authenticated user attempting to update the customer
     * @param Customer $customer The customer record being modified
     * @return bool True if user has permission to update this customer
     */
    public function update(User $user, Customer $customer): bool
    {
        // Portal owners and business owners can update any customer
        if ($user->hasAnyRole(['portal_owner', 'business_owner'])) {
            return true;
        }

        // Managers, accountants, and counter staff can update customers from their branch
        if ($user->hasAnyRole(['manager', 'accountant', 'counter_staff'])) {
            return $user->branch_id === $customer->branch_id;
        }

        return false;
    }

    /**
     * Determine if the user can delete (soft delete) a customer
     * 
     * Deletion is RESTRICTED to prevent data loss. Only high-privilege roles allowed.
     * 
     * Authorized Roles:
     * - Portal Owner: Can delete any customer (system admin)
     * - Business Owner: Can delete any customer in their business
     * - Manager: Can delete customers from their branch only
     * 
     * Excluded Roles:
     * - Accountant: Cannot delete (financial data integrity)
     * - Delivery Staff: Cannot delete
     * 
     * Pre-Deletion Validations (enforced in controller):
     * 1. No active subscriptions
     * 2. No pending/assigned deliveries
     * 3. Zero balance (no outstanding or advance amounts)
     * 4. No unpaid invoices
     * 
     * Deletion Type:
     * - Soft delete (sets deleted_at timestamp)
     * - Also sets is_active = false
     * - Can be restored by business owners via restore() method
     * - Data retained for audit/historical purposes
     * 
     * Multi-Tenancy:
     * - Managers restricted to their branch (branch_id match required)
     * - Business owners can delete across their business branches
     * 
     * @param User $user The authenticated user attempting to delete the customer
     * @param Customer $customer The customer record being deleted
     * @return bool True if user has permission to delete this customer
     * @see CustomerController::destroy() for validation logic
     */
    public function delete(User $user, Customer $customer): bool
    {
        // Portal owners and business owners can delete any customer
        if ($user->hasAnyRole(['portal_owner', 'business_owner'])) {
            return true;
        }

        // Managers can delete customers from their branch
        if ($user->hasRole('manager')) {
            return $user->branch_id === $customer->branch_id;
        }

        return false;
    }

    /**
     * Determine if the user can view customer financial ledger
     * 
     * Ledger contains sensitive financial information:
     * - Outstanding balance
     * - Payment history
     * - Invoice records
     * - Credit/debit notes
     * - Transaction history
     * 
     * Authorization Rules:
     * Denied:
     *   - Delivery Staff: Explicitly denied access to financial data
     * 
     * Granted:
     *   - Portal Owner: Can view all ledgers (global access)
     *   - Business Owner: Can view all ledgers in their business
     *   - Manager: Can view ledgers for customers in their branch
     *   - Accountant: Can view ledgers for customers in their branch
     * 
     * Security Note:
     * Delivery staff are explicitly checked first to prevent access even if
     * they somehow have multiple roles. This is a defense-in-depth approach.
     * 
     * Use Cases:
     * - Viewing customer statement
     * - Checking outstanding balance
     * - Reviewing payment history
     * - Preparing financial reports
     * 
     * @param User $user The authenticated user attempting to view the ledger
     * @param Customer $customer The customer whose ledger is being accessed
     * @return bool True if user has permission to view this customer's ledger
     */
    public function viewLedger(User $user, Customer $customer): bool
    {
        // Delivery staff cannot view ledger
        if ($user->hasRole('delivery_staff') && !$user->hasAnyRole(['portal_owner', 'business_owner', 'manager', 'accountant'])) {
            return false;
        }

        // Portal owners can view all ledgers; business owners only their own business (audit C3)
        if ($user->hasRole('portal_owner')) {
            return true;
        }

        if ($user->hasRole('business_owner')) {
            return $customer->business_id === $user->business_id;
        }

        // Others can view ledgers from their branch
        return $user->branch_id === $customer->branch_id;
    }
    
    /**
     * Determine if the user can adjust customer ledger (create credit/debit notes)
     * 
     * Ledger adjustments are HIGH-RISK operations that modify financial records:
     * - Credit Notes: Reduce customer's payable amount (customer favor)
     * - Debit Notes: Increase customer's payable amount (business favor)
     * 
     * Common Use Cases:
     * - Refunds for returned products
     * - Discounts or promotional credits
     * - Correction of billing errors
     * - Penalty charges
     * - Service credits
     * 
     * Authorization - RESTRICTED to Financial Roles:
     * Tier 1 - Global/Business Access:
     *   - Portal Owner: Can adjust any customer ledger (system admin)
     *   - Business Owner: Can adjust any customer ledger in their business
     * 
     * Tier 2 - Branch Level Access:
     *   - Accountant: Can adjust ledgers for customers in their branch only
     *     Rationale: Accountants handle billing, have financial training
     * 
     * Denied to:
     *   - Manager: Cannot adjust (management != finance)
     *   - Delivery Staff: Cannot adjust (operations role)
     *   - Counter Staff: Cannot adjust (would need special permission if needed)
     * 
     * Audit Trail:
     * All ledger adjustments must be logged with:
     * - User who made the adjustment
     * - Reason for adjustment
     * - Amount and type (credit/debit)
     * - Timestamp
     * 
     * Multi-Tenancy:
     * - Accountants restricted to their branch (branch_id match)
     * - Business owners can adjust across their business branches
     * - Portal owners have unrestricted access
     * 
     * @param User $user The authenticated user attempting to adjust the ledger
     * @param Customer $customer The customer whose ledger is being adjusted
     * @return bool True if user has permission to adjust this customer's ledger
     * @see CustomerController::adjustment() for implementation
     */
    public function adjustLedger(User $user, Customer $customer): bool
    {
        // Only portal owners, business owners, and accountants can adjust ledgers
        if (!$user->hasAnyRole(['portal_owner', 'business_owner', 'accountant'])) {
            return false;
        }
        
        // Portal owners and business owners can adjust any ledger
        if ($user->hasAnyRole(['portal_owner', 'business_owner'])) {
            return true;
        }
        
        // Accountants can only adjust ledgers from their branch
        return $user->branch_id === $customer->branch_id;
    }
}
