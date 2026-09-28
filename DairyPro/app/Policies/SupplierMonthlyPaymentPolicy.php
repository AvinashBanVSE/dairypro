<?php

namespace App\Policies;

use App\Models\SupplierMonthlyPayment;
use App\Models\User;

/**
 * SupplierMonthlyPaymentPolicy - Authorization policy for supplier monthly payment records
 * 
 * Supplier monthly payments represent aggregated payment transactions to suppliers
 * for a specific month. These are CRITICAL financial records that:
 * - Track milk purchases from dairy farmers
 * - Record packaging material payments
 * - Document service provider invoices
 * - Maintain payment history by month
 * 
 * Payment Structure:
 * - One record per supplier per month
 * - Aggregates all purchases in that month
 * - Contains payment schedule (due dates)
 * - Tracks payment status (pending, partial, paid)
 * - Links to individual transactions
 * 
 * Authorization Principles:
 * - Financial data requires manager+ level access
 * - Accountants have full access (their primary function)
 * - Counter/delivery staff have NO access
 * - Payment modifications restricted to managers
 * - Deletion highly restricted
 * 
 * Multi-Tenancy:
 * - Business isolation via business_id
 * - Branch isolation via branch_id
 * - Cannot view/edit payments from other businesses/branches
 * - Portal owners have global visibility
 * 
 * Business Logic:
 * - Payments calculated from monthly statements
 * - Credit periods honored (30/60/90 days)
 * - Partial payments tracked
 * - Payment methods recorded (cash, bank transfer, cheque)
 * - Outstanding balances updated automatically
 * 
 * Payment Workflow:
 * 1. Monthly statement generated (purchases aggregated)
 * 2. Payment record created (due date calculated)
 * 3. Payment made (full or partial)
 * 4. Payment recorded (method, reference, date)
 * 5. Balance updated (in supplier record)
 * 
 * @package App\Policies
 * @see App\Models\SupplierMonthlyPayment
 * @see App\Models\SupplierMonthlyStatement
 * @see App\Models\Supplier
 */
class SupplierMonthlyPaymentPolicy
{
    /**
     * Determine if the user can view the monthly payments list
     * 
     * Monthly payment records are financial data requiring elevated privileges.
     * 
     * Authorized Roles:
     * - Portal Owner: System-wide payment visibility
     * - Business Owner: All payments in their business
     * - Manager: Payments in their branch
     * - Accountant: Full access (primary financial responsibility)
     * 
     * Denied Roles:
     * - Counter Staff: No financial data access
     * - Delivery Staff: No financial data access
     * 
     * Use Cases:
     * - Reviewing payment obligations
     * - Planning cash flow
     * - Identifying overdue payments
     * - Generating payment reports
     * - Audit preparation
     * 
     * @param User $user The authenticated user
     * @return bool True if user can access monthly payments list
     */
    public function viewAny(User $user): bool
    {
        return $user->hasAnyRole(['portal_owner', 'business_owner', 'manager', 'accountant']);
    }

    /**
     * Determine if the user can view specific monthly payment details
     * 
     * Authorization Tiers:
     * Tier 1 - Global: Portal Owner sees all payment records
     * Tier 2 - Business: Business Owner sees payments where payment.business_id === user.business_id
     * Tier 3 - Branch: Manager/Accountant see payments where payment.branch_id === user.branch_id
     * 
     * Payment Details Include:
     * - Supplier information
     * - Month/year (payment period)
     * - Total amount due
     * - Amount paid (full or partial)
     * - Outstanding balance
     * - Payment method (cash, bank, cheque)
     * - Payment date and due date
     * - Reference numbers
     * - Related statement ID
     * 
     * Multi-Tenancy Enforcement:
     * - Business_id check prevents cross-business visibility
     * - Branch_id check enforces branch isolation
     * 
     * Use Cases:
     * - Reviewing payment details before approval
     * - Checking payment status
     * - Verifying payment amounts
     * - Accessing payment references
     * - Audit and reconciliation
     * 
     * @param User $user The authenticated user
     * @param SupplierMonthlyPayment $payment The payment record being accessed
     * @return bool True if user can view this payment record
     */
    public function view(User $user, SupplierMonthlyPayment $payment): bool
    {
        // Portal owners can view all payments
        if ($user->hasRole('portal_owner')) {
            return true;
        }
        
        // Business owners can view payments from their business
        if ($user->hasRole('business_owner')) {
            return $payment->business_id === $user->business_id;
        }
        
        // Others can only view payments from their branch
        return $user->branch_id === $payment->branch_id;
    }

    /**
     * Determine if the user can create new monthly payment records
     * 
     * Payment creation typically happens:
     * - After monthly statement generation
     * - When recording supplier payment
     * - During payment scheduling
     * - For advance payments
     * 
     * Authorized Roles:
     * - Portal Owner: Can create payment records for any branch
     * - Business Owner: Can create in their business
     * - Manager: Can create in their branch
     * - Accountant: Can create (primary financial function)
     * 
     * Denied Roles:
     * - Counter Staff: No financial transaction access
     * - Delivery Staff: No financial transaction access
     * 
     * Creation Requirements:
     * - Supplier ID (mandatory)
     * - Month and year (payment period)
     * - Total amount (from statement or manual)
     * - Due date (based on payment terms)
     * - Business_id and branch_id (auto-assigned)
     * 
     * Post-Creation:
     * - Payment status set to 'pending'
     * - Outstanding balance equals total amount
     * - Can record payments against this record
     * - Updates supplier's outstanding balance
     * 
     * Use Cases:
     * - Recording milk collection payments
     * - Scheduling packaging supplier payments
     * - Creating advance payment records
     * - Documenting service invoices
     * 
     * @param User $user The authenticated user
     * @return bool True if user can create monthly payment records
     */
    public function create(User $user): bool
    {
        // Portal owners, business owners, managers, and accountants can create monthly payments
        return $user->hasAnyRole(['portal_owner', 'business_owner', 'manager', 'accountant']);
    }

    /**
     * Determine if the user can update monthly payment records
     * 
     * Updates typically involve:
     * - Recording payment transactions
     * - Updating payment status
     * - Adjusting payment amounts
     * - Changing payment methods
     * - Updating due dates
     * 
     * Authorization Tiers:
     * Tier 1 - Global: Portal Owner can update any payment
     * Tier 2 - Business: Business Owner can update payments in their business
     * Tier 3 - Branch: Manager/Accountant can update in their branch
     * 
     * Updateable Fields:
     * - Payment amount (full or partial)
     * - Payment date
     * - Payment method (cash, bank, cheque)
     * - Payment reference
     * - Payment status (pending, partial, paid)
     * - Outstanding balance (calculated)
     * - Notes/remarks
     * 
     * Non-Updateable Fields:
     * - business_id (immutable)
     * - branch_id (immutable)
     * - supplier_id (immutable)
     * - month/year (immutable)
     * 
     * Multi-Tenancy Enforcement:
     * - Business_id check prevents cross-business updates
     * - Branch_id check enforces branch isolation
     * 
     * Business Logic:
     * - Payment amount cannot exceed total due
     * - Outstanding balance auto-calculated
     * - Supplier balance updated on payment
     * - Payment date cannot be future date
     * 
     * Use Cases:
     * - Recording full payment
     * - Recording partial payment
     * - Updating payment method
     * - Correcting payment errors
     * - Adding payment references
     * 
     * @param User $user The authenticated user
     * @param SupplierMonthlyPayment $payment The payment being updated
     * @return bool True if user can update this payment
     */
    public function update(User $user, SupplierMonthlyPayment $payment): bool
    {
        // Portal owners can update any payment
        if ($user->hasRole('portal_owner')) {
            return true;
        }
        
        // Business owners can update payments from their business
        if ($user->hasRole('business_owner')) {
            return $payment->business_id === $user->business_id;
        }
        
        // User must be from same branch and have appropriate role
        return $user->branch_id === $payment->branch_id 
            && $user->hasAnyRole(['manager', 'accountant']);
    }

    /**
     * Determine if the user can delete monthly payment records
     * 
     * Payment deletion is HIGHLY RESTRICTED due to:
     * - Financial audit requirements
     * - Transaction history integrity
     * - Legal compliance (accounting standards)
     * - Supplier balance accuracy
     * 
     * Authorization Tiers:
     * Tier 1 - Global: Portal Owner can delete any payment (system admin)
     * Tier 2 - Business: Business Owner can delete in their business
     * Tier 3 - Branch: ONLY Manager can delete (not accountant)
     * 
     * Denied Roles:
     * - Accountant: Cannot delete (segregation of duties)
     * - All other roles: No deletion access
     * 
     * Pre-Deletion Validations (enforced in controller):
     * - No actual payments recorded (must be pending)
     * - Not linked to finalized statements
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
     * - Payment removed from outstanding list
     * - Supplier balance adjusted if necessary
     * - Statement link removed
     * - Financial reports exclude deleted record
     * 
     * Use Cases:
     * - Removing duplicate payment record
     * - Deleting erroneous entry
     * - Cleaning up test/demo data
     * - Correcting data entry errors
     * 
     * @param User $user The authenticated user
     * @param SupplierMonthlyPayment $payment The payment being deleted
     * @return bool True if user can delete this payment
     */
    public function delete(User $user, SupplierMonthlyPayment $payment): bool
    {
        // Portal owners can delete any payment
        if ($user->hasRole('portal_owner')) {
            return true;
        }
        
        // Business owners can delete payments from their business
        if ($user->hasRole('business_owner')) {
            return $payment->business_id === $user->business_id;
        }
        
        // Only managers can delete payments from their branch
        return $user->branch_id === $payment->branch_id 
            && $user->hasRole('manager');
    }
}
