<?php

namespace App\Policies;

use App\Models\User;
use App\Models\Payment;

/**
 * PaymentPolicy - Authorization for customer payment transactions
 * 
 * Payments record customer payments against invoices/deliveries.
 * Financial data requiring accountant-level access for sensitive operations.
 * 
 * Authorization: Counter staff can record, accountants verify/reconcile, managers refund.
 * Status-Based: Completed payments cannot be modified, only refunded.
 * Multi-Tenancy: Branch-scoped, business-isolated.
 * 
 * @package App\Policies
 * @see App\Models\Payment
 * @see App\Services\Ledger\LedgerService
 */
class PaymentPolicy
{
    /**
     * Determine if the user can view any payments
     */
    public function viewAny(User $user): bool
    {
        // Business Owner, Manager, Accountant can view payments
        return $user->hasAnyRole(['business_owner', 'manager', 'accountant', 'portal_owner']);
    }

    /**
     * Determine if the user can view the payment
     */
    public function view(User $user, Payment $payment): bool
    {
        // Business Owner can view all payments
        if ($this->canManage($user, $payment)) {
            return true;
        }

        // Manager and Accountant can only view payments from their branch
        if ($user->hasAnyRole(['manager', 'accountant'])) {
            return $user->branch_id === $payment->branch_id;
        }

        return false;
    }

    /**
     * Determine if the user can create payments
     */
    public function create(User $user): bool
    {
        // Business Owner, Manager, Accountant, Counter Staff can create payments
        return $user->hasAnyRole(['business_owner', 'manager', 'accountant', 'counter_staff', 'portal_owner']);
    }

    /**
     * Determine if the user can update the payment
     */
    public function update(User $user, Payment $payment): bool
    {
        // Cannot update completed or cancelled payments
        if (in_array($payment->status, ['completed', 'cancelled', 'refunded'])) {
            return false;
        }

        // Business Owner can update all payments
        if ($this->canManage($user, $payment)) {
            return true;
        }

        // Manager and Accountant can only update payments from their branch
        if ($user->hasAnyRole(['manager', 'accountant'])) {
            return $user->branch_id === $payment->branch_id;
        }

        return false;
    }

    /**
     * Determine if the user can delete/void the payment
     */
    public function delete(User $user, Payment $payment): bool
    {
        // Cannot delete completed payments
        if ($payment->status === 'completed') {
            return false;
        }

        // Only Business Owner and Manager can void payments
        if ($user->hasAnyRole(['business_owner', 'manager', 'portal_owner'])) {
            // Business Owner can void any payment
            if ($this->canManage($user, $payment)) {
                return true;
            }

            // Manager can only void payments from their branch
            return $user->branch_id === $payment->branch_id;
        }

        return false;
    }

    /**
     * Determine if the user can process refund
     */
    public function refund(User $user, Payment $payment): bool
    {
        // Only completed payments can be refunded
        if ($payment->status !== 'completed') {
            return false;
        }

        // Only Business Owner and Manager can process refunds
        if ($user->hasAnyRole(['business_owner', 'manager', 'portal_owner'])) {
            // Business Owner can refund any payment
            if ($this->canManage($user, $payment)) {
                return true;
            }

            // Manager can only refund payments from their branch
            return $user->branch_id === $payment->branch_id;
        }

        return false;
    }

    /**
     * Determine if the user can view payment details (sensitive)
     */
    public function viewSensitiveData(User $user, Payment $payment): bool
    {
        // Business Owner and Accountant can view sensitive payment data
        if ($user->hasAnyRole(['business_owner', 'accountant', 'portal_owner'])) {
            // Business Owner can view any payment details
            if ($this->canManage($user, $payment)) {
                return true;
            }

            // Accountant can only view payment details from their branch
            return $user->branch_id === $payment->branch_id;
        }

        return false;
    }

    /**
     * Determine if the user can download payment receipt
     */
    public function downloadReceipt(User $user, Payment $payment): bool
    {
        // Business Owner, Manager, Accountant, Counter Staff can download receipts
        if ($user->hasAnyRole(['business_owner', 'manager', 'accountant', 'counter_staff', 'portal_owner'])) {
            // Business Owner can download any receipt
            if ($this->canManage($user, $payment)) {
                return true;
            }

            // Others can only download receipts from their branch
            return $user->branch_id === $payment->branch_id;
        }

        return false;
    }

    /**
     * Determine if the user can verify payment
     */
    public function verify(User $user, Payment $payment): bool
    {
        // Only Business Owner and Accountant can verify payments
        if ($user->hasAnyRole(['business_owner', 'accountant', 'portal_owner'])) {
            // Business Owner can verify any payment
            if ($this->canManage($user, $payment)) {
                return true;
            }

            // Accountant can only verify payments from their branch
            return $user->branch_id === $payment->branch_id;
        }

        return false;
    }

    /**
     * Determine if the user can reconcile payments
     */
    public function reconcile(User $user): bool
    {
        // Only Business Owner and Accountant can reconcile payments
        return $user->hasAnyRole(['business_owner', 'accountant', 'portal_owner']);
    }

    /**
     * Portal owners manage any payment; business owners are restricted to
     * payments of their own business (audit C3).
     */
    private function canManage(User $user, Payment $payment): bool
    {
        if ($user->hasRole('portal_owner')) {
            return true;
        }

        if ($user->hasRole('business_owner')) {
            return $payment->business_id === $user->business_id;
        }

        return false;
    }
}
