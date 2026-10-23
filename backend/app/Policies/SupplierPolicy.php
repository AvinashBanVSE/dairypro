<?php

declare(strict_types=1);

namespace App\Policies;

use App\Models\Supplier;
use App\Models\User;

/**
 * SupplierPolicy - Authorization policy for supplier management
 *
 * Suppliers are CRITICAL to dairy operations as they provide:
 * - Raw milk from dairy farmers
 * - Packaging materials (bottles, caps, labels)
 * - Consumables (fuel, cleaning supplies)
 * - Equipment and machinery
 *
 * Supplier Structure:
 * - Can be branch-specific (local supplier)
 * - Can be business-wide (corporate contract)
 * - Contains contact, payment terms, credit details
 * - Tracks outstanding balances and payment history
 *
 * Authorization Principles:
 * - All authenticated users can view supplier list (for selection)
 * - Detail access requires business/branch association
 * - Creation allowed for managers and accountants
 * - Updates restricted to same business/branch
 * - Deletion highly restricted (manager+ only)
 *
 * Multi-Tenancy:
 * - Business isolation via business_id
 * - Branch isolation via branch_id
 * - Cannot view/edit suppliers from other businesses
 * - Portal owners have global visibility
 *
 * Business Logic:
 * - Cannot delete supplier with outstanding balance
 * - Cannot delete supplier with pending orders
 * - Supplier credit limit enforced in purchasing
 * - Payment terms affect invoice due dates
 *
 * Supplier Types:
 * - Dairy Farmers: Provide raw milk
 * - Packaging Suppliers: Bottles, caps, labels
 * - Service Providers: Maintenance, transport
 * - Utility Providers: Electricity, water
 *
 * @see App\Models\Supplier
 * @see App\Http\Controllers\Api\SupplierController
 * @see App\Models\SupplierMonthlyPayment
 * @see App\Models\SupplierMonthlyStatement
 */
class SupplierPolicy
{
    /**
     * Determine if the user can view the suppliers list
     *
     * This is intentionally permissive to allow all authenticated users
     * to select suppliers during transactions (purchases, payments).
     *
     * Authorized Roles:
     * - ALL authenticated users (counter staff, delivery, manager, accountant, etc.)
     *
     * Rationale:
     * - Counter staff need to record supplier deliveries
     * - Accountants need to create purchase orders
     * - Managers need to add/update supplier records
     * - Selection dropdowns require list access
     *
     * Data Filtering:
     * - Controller filters results by business_id/branch_id
     * - Users only see suppliers relevant to their context
     * - Detail access still requires proper authorization
     *
     * Use Cases:
     * - Selecting supplier for purchase order
     * - Recording goods receipt
     * - Creating supplier payment
     * - Generating supplier statements
     *
     * @param  User  $user  The authenticated user
     * @return bool Always true for authenticated users
     */
    public function viewAny(User $user): bool
    {
        return true; // All authenticated users can view suppliers list
    }

    /**
     * Determine if the user can view specific supplier details
     *
     * Authorization Tiers:
     * Tier 1 - Global: Portal Owner sees all suppliers system-wide
     * Tier 2 - Business: Business Owner sees suppliers where supplier.business_id === user.business_id
     * Tier 3 - Branch: Staff see suppliers where supplier.branch_id === user.branch_id
     *
     * Supplier Details Include:
     * - Contact information (name, phone, email, address)
     * - Payment terms (credit days, credit limit)
     * - Outstanding balance
     * - Payment history
     * - Purchase history
     * - Bank account details
     * - Tax registration numbers
     *
     * Multi-Tenancy Enforcement:
     * - Business_id check prevents cross-business access
     * - Branch_id check enforces branch isolation
     * - No role can see suppliers outside their scope
     *
     * Use Cases:
     * - Viewing supplier profile before placing order
     * - Checking credit limit availability
     * - Reviewing payment terms
     * - Accessing contact details
     * - Generating supplier reports
     *
     * @param  User  $user  The authenticated user
     * @param  Supplier  $supplier  The supplier record being accessed
     * @return bool True if user can view this supplier's details
     */
    public function view(User $user, Supplier $supplier): bool
    {
        // Only portal/business owners, managers, and accountants can view suppliers.
        // Delivery staff, counter staff, and other operational roles do not need
        // supplier visibility — restricting them here prevents accidental data
        // exposure (financial terms, balances, purchase history).
        if (! $user->hasAnyRole(['portal_owner', 'business_owner', 'manager', 'accountant'])) {
            return false;
        }

        // Portal owners can view all suppliers
        if ($user->hasRole('portal_owner')) {
            return true;
        }

        // Business owners can view suppliers from their business
        if ($user->hasRole('business_owner')) {
            return $supplier->business_id === $user->business_id;
        }

        // Managers and accountants can only view suppliers from their branch
        return $user->branch_id === $supplier->branch_id;
    }

    /**
     * Determine if the user can create new suppliers
     *
     * Supplier creation is a critical business operation that establishes
     * new vendor relationships and payment obligations.
     *
     * Authorized Roles:
     * - Portal Owner: Can create suppliers for any business/branch
     * - Business Owner: Can create suppliers in their business
     * - Manager: Can create suppliers in their branch
     * - Accountant: Can create suppliers (purchasing responsibility)
     *
     * Denied Roles:
     * - Counter Staff: Cannot create suppliers (operational only)
     * - Delivery Staff: Cannot create suppliers
     *
     * Creation Requirements:
     * - Supplier name (unique within branch)
     * - Contact information (phone, email)
     * - Payment terms (credit days, credit limit)
     * - Supplier type (dairy farmer, packaging, service, etc.)
     * - Business_id (auto-assigned from user)
     * - Branch_id (scoped to user's branch)
     *
     * Post-Creation:
     * - Opening balance can be set
     * - Bank details can be added
     * - Purchase orders can be created
     * - Payment schedule established
     *
     * Use Cases:
     * - Onboarding new dairy farmer
     * - Adding new packaging supplier
     * - Registering service provider
     * - Setting up utility account
     *
     * @param  User  $user  The authenticated user
     * @return bool True if user can create suppliers
     */
    public function create(User $user): bool
    {
        // Portal owners, business owners, managers, and accountants can create suppliers
        return $user->hasAnyRole(['portal_owner', 'business_owner', 'manager', 'accountant']);
    }

    /**
     * Determine if the user can update supplier details
     *
     * Updates affect supplier configuration, contact details, and payment terms.
     * Outstanding balance and transaction history are NOT updated here.
     *
     * Authorization Tiers:
     * Tier 1 - Global: Portal Owner can update any supplier
     * Tier 2 - Business: Business Owner can update suppliers where supplier.business_id === user.business_id
     * Tier 3 - Branch: Manager/Accountant can update where supplier.branch_id === user.branch_id
     *
     * Updateable Fields:
     * - Contact information (name, phone, email, address)
     * - Payment terms (credit days, credit limit)
     * - Bank account details
     * - Tax registration numbers
     * - Supplier type/category
     * - Active status
     *
     * Non-Updateable Fields:
     * - business_id (immutable, multi-tenancy enforcement)
     * - branch_id (immutable, organizational structure)
     * - Outstanding balance (updated via transactions only)
     *
     * Multi-Tenancy Enforcement:
     * - Business_id check prevents cross-business updates
     * - Branch_id check enforces branch isolation
     * - Role verification ensures proper authorization
     *
     * Use Cases:
     * - Updating supplier contact details
     * - Changing payment terms
     * - Adding bank account information
     * - Increasing/decreasing credit limit
     * - Deactivating discontinued supplier
     *
     * @param  User  $user  The authenticated user
     * @param  Supplier  $supplier  The supplier being updated
     * @return bool True if user can update this supplier
     */
    public function update(User $user, Supplier $supplier): bool
    {
        // Portal owners can update any supplier
        if ($user->hasRole('portal_owner')) {
            return true;
        }

        // Business owners can update suppliers from their business
        if ($user->hasRole('business_owner')) {
            return $supplier->business_id === $user->business_id;
        }

        // User must be from same branch and have appropriate role
        return $user->branch_id === $supplier->branch_id
            && $user->hasAnyRole(['manager', 'accountant']);
    }

    /**
     * Determine if the user can delete the supplier
     *
     * Supplier deletion is EXTREMELY RESTRICTED due to:
     * - Financial obligations (outstanding balances)
     * - Historical records (transaction history)
     * - Audit requirements (financial compliance)
     * - Referential integrity (linked records)
     *
     * Authorization Tiers:
     * Tier 1 - Global: Portal Owner can delete any supplier (system admin)
     * Tier 2 - Business: Business Owner can delete suppliers in their business
     * Tier 3 - Branch: ONLY Manager can delete (not accountant)
     *
     * Denied Roles:
     * - Accountant: Cannot delete (financial records protection)
     * - All other roles: No deletion access
     *
     * Pre-Deletion Validations (enforced in controller):
     * - No outstanding balance (must be zero)
     * - No pending purchase orders
     * - No pending deliveries
     * - No recent transactions (e.g., last 30 days)
     * - Manager confirmation required
     *
     * Deletion Type:
     * - SOFT DELETE (deleted_at timestamp)
     * - Record retained in database
     * - Hidden from active lists
     * - Can be restored if needed
     * - Transaction history preserved
     *
     * Multi-Tenancy Enforcement:
     * - Business_id check prevents cross-business deletion
     * - Branch_id check enforces branch isolation
     * - Only manager role at branch level (not accountant)
     *
     * Impact of Deletion:
     * - Supplier hidden from selection dropdowns
     * - Historical reports still show supplier name
     * - Cannot create new transactions with supplier
     * - Outstanding balance must be settled first
     *
     * Use Cases:
     * - Removing duplicate supplier record
     * - Deleting test/demo supplier
     * - Removing inactive supplier with no history
     * - Cleaning up erroneous entries
     *
     * @param  User  $user  The authenticated user
     * @param  Supplier  $supplier  The supplier being deleted
     * @return bool True if user can delete this supplier
     */
    public function delete(User $user, Supplier $supplier): bool
    {
        // Portal owners can delete any supplier
        if ($user->hasRole('portal_owner')) {
            return true;
        }

        // Business owners can delete suppliers from their business
        if ($user->hasRole('business_owner')) {
            return $supplier->business_id === $user->business_id;
        }

        // Only managers can delete suppliers from their branch
        return $user->branch_id === $supplier->branch_id
            && $user->hasRole('manager');
    }
}
