<?php

namespace App\Policies;

use App\Models\User;
use App\Models\CounterSale;

/**
 * CounterSalePolicy - Authorization for direct counter/walk-in sales
 * 
 * Counter sales represent immediate cash/card transactions at branch counter.
 * Critical for daily revenue and inventory management.
 * 
 * Authorization: Counter staff can create/view own sales, managers oversee all branch sales.
 * Multi-Tenancy: Branch-scoped via branch_id, staff-scoped via sold_by.
 * Payment Processing: Only unpaid sales can be modified, managers can void completed sales.
 * 
 * @package App\Policies
 * @see App\Models\CounterSale
 * @see App\Services\POS\POSService
 */
class CounterSalePolicy
{
    /**
     * Determine if the user can view any counter sales
     */
    public function viewAny(User $user): bool
    {
        // Business Owner, Manager, Accountant, Counter Staff can view counter sales
        return $user->hasAnyRole(['business_owner', 'manager', 'accountant', 'counter_staff', 'portal_owner']);
    }

    /**
     * Determine if the user can view the counter sale
     */
    public function view(User $user, CounterSale $sale): bool
    {
        // Business Owner can view all counter sales
        if ($this->canManage($user, $sale)) {
            return true;
        }

        // Manager and Accountant can view counter sales from their branch
        if ($user->hasAnyRole(['manager', 'accountant'])) {
            return $user->branch_id === $sale->branch_id;
        }

        // Counter Staff can only view their own sales
        if ($user->hasRole('counter_staff')) {
            return $sale->sold_by === $user->id;
        }

        return false;
    }

    /**
     * Determine if the user can create counter sales
     */
    public function create(User $user): bool
    {
        // Business Owner, Manager, Counter Staff can create counter sales
        return $user->hasAnyRole(['business_owner', 'manager', 'counter_staff', 'portal_owner']);
    }

    /**
     * Determine if the user can update the counter sale
     */
    public function update(User $user, CounterSale $sale): bool
    {
        // Only allow update if sale is pending (not completed/paid)
        if ($sale->payment_status === 'paid') {
            return false;
        }

        // Business Owner can update all counter sales
        if ($this->canManage($user, $sale)) {
            return true;
        }

        // Manager can update counter sales from their branch
        if ($user->hasRole('manager')) {
            return $user->branch_id === $sale->branch_id;
        }

        // Counter Staff can only update their own pending sales
        if ($user->hasRole('counter_staff')) {
            return $sale->sold_by === $user->id;
        }

        return false;
    }

    /**
     * Determine if the user can void/cancel the counter sale
     */
    public function void(User $user, CounterSale $sale): bool
    {
        // Only Business Owner and Manager can void sales
        if ($user->hasAnyRole(['business_owner', 'manager', 'portal_owner'])) {
            // Business Owner can void any sale
            if ($this->canManage($user, $sale)) {
                return true;
            }

            // Manager can only void sales from their branch
            return $user->branch_id === $sale->branch_id;
        }

        return false;
    }

    /**
     * Determine if the user can view daily summary
     */
    public function viewDailySummary(User $user): bool
    {
        // Business Owner, Manager, Accountant can view daily summary
        return $user->hasAnyRole(['business_owner', 'manager', 'accountant', 'portal_owner']);
    }

    /**
     * Determine if the user can view counter staff performance
     */
    public function viewStaffPerformance(User $user): bool
    {
        // Only Business Owner and Manager can view staff performance
        return $user->hasAnyRole(['business_owner', 'manager', 'portal_owner']);
    }

    /**
     * Determine if the user can process payment for the counter sale
     */
    public function processPayment(User $user, CounterSale $sale): bool
    {
        // Business Owner, Manager, Counter Staff can process payment
        if ($user->hasAnyRole(['business_owner', 'manager', 'portal_owner'])) {
            // Business Owner can process payment for any sale
            if ($this->canManage($user, $sale)) {
                return true;
            }

            // Manager can only process payment for sales in their branch
            return $user->branch_id === $sale->branch_id;
        }

        // Counter Staff can only process payment for their own sales
        if ($user->hasRole('counter_staff')) {
            return $sale->sold_by === $user->id;
        }

        return false;
    }

    /**
     * Portal owners manage any counter sale; business owners are restricted to
     * sales of their own business (audit C3).
     */
    private function canManage(User $user, CounterSale $sale): bool
    {
        if ($user->hasRole('portal_owner')) {
            return true;
        }

        if ($user->hasRole('business_owner')) {
            return $sale->business_id === $user->business_id;
        }

        return false;
    }
}
