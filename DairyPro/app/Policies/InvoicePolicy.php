<?php

namespace App\Policies;

use App\Models\User;
use App\Models\Invoice;

/**
 * InvoicePolicy - Authorization for monthly customer invoices
 * 
 * Invoices aggregate monthly deliveries and generate customer billing.
 * Core financial document requiring strict access control.
 * 
 * Authorization: Accountants and managers control invoice lifecycle.
 * Status-Based: Paid/cancelled invoices cannot be modified.
 * Multi-Tenancy: Branch-scoped, filtered by business_id.
 * 
 * @package App\Policies
 * @see App\Models\Invoice
 * @see App\Services\Billing\InvoiceGeneratorService
 */
class InvoicePolicy
{
    /**
     * Determine if the user can view any invoices
     */
    public function viewAny(User $user): bool
    {
        // Business Owner, Manager, Accountant, Counter Staff can view invoices
        return $user->hasAnyRole(['business_owner', 'manager', 'accountant', 'counter_staff', 'portal_owner']);
    }

    /**
     * Determine if the user can view the invoice
     */
    public function view(User $user, Invoice $invoice): bool
    {
        // Business Owner can view all invoices
        if ($this->canManage($user, $invoice)) {
            return true;
        }

        // Manager, Accountant, and Counter Staff can only view invoices from their branch
        if ($user->hasAnyRole(['manager', 'accountant', 'counter_staff'])) {
            return $user->branch_id === $invoice->branch_id;
        }

        return false;
    }

    /**
     * Determine if the user can create invoices
     */
    public function create(User $user): bool
    {
        // Business Owner, Manager, Accountant, Counter Staff can create invoices
        return $user->hasAnyRole(['business_owner', 'manager', 'accountant', 'counter_staff', 'portal_owner']);
    }

    /**
     * Determine if the user can update the invoice
     */
    public function update(User $user, Invoice $invoice): bool
    {
        // Cannot update paid or cancelled invoices
        if (in_array($invoice->status, ['paid', 'cancelled'])) {
            return false;
        }

        // Business Owner can update all invoices
        if ($this->canManage($user, $invoice)) {
            return true;
        }

        // Manager and Accountant can only update invoices from their branch
        if ($user->hasAnyRole(['manager', 'accountant'])) {
            return $user->branch_id === $invoice->branch_id;
        }

        return false;
    }

    /**
     * Determine if the user can delete/cancel the invoice
     */
    public function delete(User $user, Invoice $invoice): bool
    {
        // Cannot delete paid invoices
        if ($invoice->status === 'paid') {
            return false;
        }

        // Only Business Owner and Manager can cancel invoices
        if ($user->hasAnyRole(['business_owner', 'manager', 'portal_owner'])) {
            // Business Owner can cancel any invoice
            if ($this->canManage($user, $invoice)) {
                return true;
            }

            // Manager can only cancel invoices from their branch
            return $user->branch_id === $invoice->branch_id;
        }

        return false;
    }

    /**
     * Determine if the user can send the invoice
     */
    public function send(User $user, Invoice $invoice): bool
    {
        // Business Owner, Manager, Accountant can send invoices
        if ($user->hasAnyRole(['business_owner', 'manager', 'accountant', 'portal_owner'])) {
            // Business Owner can send any invoice
            if ($this->canManage($user, $invoice)) {
                return true;
            }

            // Manager and Accountant can only send invoices from their branch
            return $user->branch_id === $invoice->branch_id;
        }

        return false;
    }

    /**
     * Determine if the user can download/print the invoice
     */
    public function download(User $user, Invoice $invoice): bool
    {
        // Business Owner, Manager, Accountant can download invoices
        if ($user->hasAnyRole(['business_owner', 'manager', 'accountant', 'portal_owner'])) {
            // Business Owner can download any invoice
            if ($this->canManage($user, $invoice)) {
                return true;
            }

            // Manager and Accountant can only download invoices from their branch
            return $user->branch_id === $invoice->branch_id;
        }

        return false;
    }

    /**
     * Determine if the user can mark invoice as paid
     */
    public function markAsPaid(User $user, Invoice $invoice): bool
    {
        // Only Business Owner, Manager, and Accountant can mark as paid
        if ($user->hasAnyRole(['business_owner', 'manager', 'accountant', 'portal_owner'])) {
            // Business Owner can mark any invoice as paid
            if ($this->canManage($user, $invoice)) {
                return true;
            }

            // Manager and Accountant can only mark invoices from their branch as paid
            return $user->branch_id === $invoice->branch_id;
        }

        return false;
    }

    /**
     * Determine if the user can view invoice financial data
     */
    public function viewFinancialData(User $user): bool
    {
        // Only Business Owner, Manager, and Accountant can view financial data
        return $user->hasAnyRole(['business_owner', 'manager', 'accountant', 'portal_owner']);
    }

    /**
     * Portal owners manage any invoice; business owners are restricted to
     * invoices of their own business (audit C3).
     */
    private function canManage(User $user, Invoice $invoice): bool
    {
        if ($user->hasRole('portal_owner')) {
            return true;
        }

        if ($user->hasRole('business_owner')) {
            return $invoice->business_id === $user->business_id;
        }

        return false;
    }
}
