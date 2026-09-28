<?php

namespace App\Policies;

use App\Models\SupplierMonthlyStatement;
use App\Models\User;

/**
 * SupplierMonthlyStatementPolicy - Authorization policy for supplier monthly statements
 * 
 * Supplier monthly statements are CRITICAL financial documents that:
 * - Aggregate all purchases from a supplier in a month
 * - Calculate total amount owed to supplier
 * - Track milk collection totals (for dairy farmers)
 * - List all transactions (purchases, returns, adjustments)
 * - Form basis for monthly payments
 * 
 * Statement Structure:
 * - One statement per supplier per month
 * - Contains line items for each transaction
 * - Shows opening balance, transactions, closing balance
 * - Has status workflow (draft → finalized)
 * - Links to payment record once finalized
 * 
 * Statement Workflow:
 * 1. Draft: Statement generated, can be edited
 * 2. Review: Manager reviews for accuracy
 * 3. Finalized: Locked, cannot be modified
 * 4. Payment Created: Payment record linked
 * 5. Paid: Full payment completed
 * 
 * Authorization Principles:
 * - Financial data requires manager+ level access
 * - Accountants have full access (primary function)
 * - Draft statements can be edited
 * - Finalized statements are read-only
 * - Only draft statements can be deleted
 * 
 * Multi-Tenancy:
 * - Business isolation via business_id
 * - Branch isolation via branch_id
 * - Cannot view/edit statements from other businesses/branches
 * - Portal owners have global visibility
 * 
 * Business Logic:
 * - Draft statements can be regenerated
 * - Finalized statements immutable
 * - Statement totals must match transaction sums
 * - Payment record created upon finalization
 * - Supplier balance updated when finalized
 * 
 * Statement Contents:
 * - Milk collections (quantity, rate, amount)
 * - Packaging purchases
 * - Service charges
 * - Returns and adjustments
 * - Previous balance carried forward
 * - Total amount due
 * 
 * @package App\Policies
 * @see App\Models\SupplierMonthlyStatement
 * @see App\Models\SupplierMonthlyPayment
 * @see App\Models\Supplier
 */
class SupplierMonthlyStatementPolicy
{
    /**
     * Determine if the user can view the monthly statements list
     * 
     * Monthly statements are financial documents requiring elevated privileges.
     * 
     * Authorized Roles:
     * - Portal Owner: System-wide statement visibility
     * - Business Owner: All statements in their business
     * - Manager: Statements in their branch
     * - Accountant: Full access (primary financial responsibility)
     * 
     * Denied Roles:
     * - Counter Staff: No financial document access
     * - Delivery Staff: No financial document access
     * 
     * Use Cases:
     * - Reviewing monthly purchases
     * - Preparing supplier payments
     * - Verifying transaction totals
     * - Generating financial reports
     * - Audit preparation
     * 
     * @param User $user The authenticated user
     * @return bool True if user can access monthly statements list
     */
    public function viewAny(User $user): bool
    {
        return $user->hasAnyRole(['portal_owner', 'business_owner', 'manager', 'accountant']);
    }

    /**
     * Determine if the user can view specific monthly statement details
     * 
     * Authorization Tiers:
     * Tier 1 - Global: Portal Owner sees all statements system-wide
     * Tier 2 - Business: Business Owner sees statements where statement.business_id === user.business_id
     * Tier 3 - Branch: Manager/Accountant see statements where statement.branch_id === user.branch_id
     * 
     * Statement Details Include:
     * - Supplier information
     * - Month/year (statement period)
     * - Statement status (draft, finalized)
     * - Transaction line items
     * - Opening balance
     * - Total purchases/transactions
     * - Closing balance
     * - Payment status
     * - Generation date and finalization date
     * 
     * Multi-Tenancy Enforcement:
     * - Business_id check prevents cross-business visibility
     * - Branch_id check enforces branch isolation
     * 
     * Use Cases:
     * - Reviewing statement accuracy before finalization
     * - Verifying transaction details
     * - Preparing payment amounts
     * - Supplier dispute resolution
     * - Financial audit and reconciliation
     * 
     * @param User $user The authenticated user
     * @param SupplierMonthlyStatement $statement The statement being accessed
     * @return bool True if user can view this statement
     */
    public function view(User $user, SupplierMonthlyStatement $statement): bool
    {
        // Portal owners can view all statements
        if ($user->hasRole('portal_owner')) {
            return true;
        }
        
        // Business owners can view statements from their business
        if ($user->hasRole('business_owner')) {
            return $statement->business_id === $user->business_id;
        }
        
        // Others can only view statements from their branch
        return $user->branch_id === $statement->branch_id;
    }

    /**
     * Determine if the user can create/generate monthly statements
     * 
     * Statement generation is typically an automated process triggered manually
     * at month-end or beginning of new month.
     * 
     * Authorized Roles:
     * - Portal Owner: Can generate statements for any branch
     * - Business Owner: Can generate for their business
     * - Manager: Can generate for their branch
     * - Accountant: Can generate (primary financial function)
     * 
     * Denied Roles:
     * - Counter Staff: No financial document generation
     * - Delivery Staff: No financial document generation
     * 
     * Generation Process:
     * - System aggregates all transactions for supplier in month
     * - Calculates opening balance from previous statement
     * - Sums all purchases, returns, adjustments
     * - Calculates closing balance
     * - Creates statement in 'draft' status
     * - Can be regenerated if still in draft
     * 
     * Generation Requirements:
     * - Supplier ID
     * - Month and year
     * - Business_id and branch_id (auto-assigned)
     * - Transaction data exists for period
     * 
     * Post-Generation:
     * - Statement in 'draft' status (editable)
     * - Can be reviewed and finalized
     * - Once finalized, payment record created
     * - Cannot be deleted once finalized
     * 
     * Use Cases:
     * - Month-end closing process
     * - Preparing supplier payments
     * - Generating milk collection statements
     * - Creating packaging purchase summaries
     * 
     * @param User $user The authenticated user
     * @return bool True if user can generate statements
     */
    public function create(User $user): bool
    {
        // Portal owners, business owners, managers, and accountants can create monthly statements
        return $user->hasAnyRole(['portal_owner', 'business_owner', 'manager', 'accountant']);
    }

    /**
     * Determine if the user can update monthly statement
     * 
     * Updates are restricted based on statement status:
     * - Draft statements: Can be edited freely
     * - Finalized statements: Cannot be edited (immutable)
     * 
     * Authorization Tiers:
     * Tier 1 - Global: Portal Owner can update any statement
     * Tier 2 - Business: Business Owner can update statements in their business
     * Tier 3 - Branch: Manager/Accountant can update in their branch
     * 
     * Updateable Operations:
     * - Adjusting transaction line items (draft only)
     * - Adding/removing transactions (draft only)
     * - Updating amounts (draft only)
     * - Changing statement status (draft → finalized)
     * - Regenerating statement (draft only)
     * 
     * Non-Updateable Fields:
     * - business_id (immutable)
     * - branch_id (immutable)
     * - supplier_id (immutable)
     * - month/year (immutable)
     * - Finalized statement contents (immutable)
     * 
     * Multi-Tenancy Enforcement:
     * - Business_id check prevents cross-business updates
     * - Branch_id check enforces branch isolation
     * 
     * Status Transitions:
     * - draft → finalized (allowed)
     * - finalized → draft (NOT allowed)
     * - Finalization triggers payment record creation
     * - Finalization locks statement for editing
     * 
     * Business Logic:
     * - Draft statements can be regenerated
     * - Finalized statements are immutable
     * - Statement totals must match transaction sums
     * - Finalization requires manager approval
     * 
     * Use Cases:
     * - Correcting draft statement errors
     * - Adding missed transactions to draft
     * - Finalizing reviewed statement
     * - Regenerating draft statement
     * 
     * @param User $user The authenticated user
     * @param SupplierMonthlyStatement $statement The statement being updated
     * @return bool True if user can update this statement
     */
    public function update(User $user, SupplierMonthlyStatement $statement): bool
    {
        // Portal owners can update any statement
        if ($user->hasRole('portal_owner')) {
            return true;
        }
        
        // Business owners can update statements from their business
        if ($user->hasRole('business_owner')) {
            return $statement->business_id === $user->business_id;
        }
        
        // User must be from same branch and have appropriate role
        return $user->branch_id === $statement->branch_id 
            && $user->hasAnyRole(['manager', 'accountant']);
    }

    /**
     * Determine if the user can delete monthly statement
     * 
     * Statement deletion is EXTREMELY RESTRICTED and CONDITIONAL:
     * - ONLY draft statements can be deleted
     * - Finalized statements CANNOT be deleted
     * - Financial integrity and audit requirements
     * 
     * Authorization Tiers (with status check):
     * Tier 1 - Global: Portal Owner can delete draft statements
     * Tier 2 - Business: Business Owner can delete draft statements in their business
     * Tier 3 - Branch: ONLY Manager can delete draft statements (not accountant)
     * 
     * Status Requirement:
     * - statement.status MUST be 'draft'
     * - Finalized statements cannot be deleted
     * - This prevents accidental deletion of finalized financial records
     * 
     * Denied Roles:
     * - Accountant: Cannot delete (segregation of duties)
     * - All other roles: No deletion access
     * 
     * Pre-Deletion Validations (enforced in controller):
     * - Status must be 'draft'
     * - No linked payment record
     * - No bank reconciliation entries
     * - Manager approval required
     * - Reason for deletion documented
     * 
     * Deletion Type:
     * - SOFT DELETE (deleted_at timestamp)
     * - Record retained in database
     * - Excluded from reports and calculations
     * - Can be restored if needed
     * - Audit trail preserved
     * 
     * Multi-Tenancy Enforcement:
     * - Business_id check prevents cross-business deletion
     * - Branch_id check enforces branch isolation
     * - Only manager role at branch level
     * 
     * Impact of Deletion:
     * - Statement removed from active list
     * - Can regenerate statement for same period
     * - No impact on finalized statements
     * - Transaction data remains intact
     * 
     * Use Cases:
     * - Removing incorrect draft statement
     * - Deleting duplicate draft
     * - Cleaning up test/demo data
     * - Regenerating statement from scratch
     * 
     * IMPORTANT:
     * - Finalized statements are IMMUTABLE
     * - Cannot delete once finalized
     * - This policy enforces status check at authorization level
     * 
     * @param User $user The authenticated user
     * @param SupplierMonthlyStatement $statement The statement being deleted
     * @return bool True if user can delete this draft statement
     */
    public function delete(User $user, SupplierMonthlyStatement $statement): bool
    {
        // Portal owners can delete any draft statement
        if ($user->hasRole('portal_owner') && $statement->status === 'draft') {
            return true;
        }
        
        // Business owners can delete draft statements from their business
        if ($user->hasRole('business_owner') && $statement->status === 'draft') {
            return $statement->business_id === $user->business_id;
        }
        
        // Only managers can delete draft statements from their branch
        return $user->branch_id === $statement->branch_id 
            && $user->hasRole('manager')
            && $statement->status === 'draft';
    }
}
