<?php

declare(strict_types=1);

namespace App\Policies;

use App\Models\Subscription;
use App\Models\User;

/**
 * SubscriptionPolicy - Authorization policy for customer subscriptions
 *
 * Subscriptions are CORE to dairy business operations:
 * - Recurring daily/alternate-day milk delivery
 * - Predictable revenue stream
 * - Customer retention mechanism
 * - Automated delivery generation
 *
 * Subscription Structure:
 * - Customer-specific product orders
 * - Recurring schedule (daily, alternate days, custom)
 * - Start and end dates
 * - Delivery instructions
 * - Pause/resume capability
 * - Alternative delivery dates
 *
 * Authorization Principles:
 * - Managers control subscription lifecycle
 * - Counter staff have read-only access
 * - Accountants view for billing
 * - Branch isolation enforced
 *
 * Multi-Tenancy:
 * - Business isolation via business_id
 * - Branch isolation via branch_id
 * - Subscriptions tied to branch customers
 * - Deliveries generated for branch
 *
 * Subscription Lifecycle:
 * 1. Created: New subscription registered
 * 2. Active: Generating daily deliveries
 * 3. Paused: Temporarily stopped
 * 4. Resumed: Reactivated after pause
 * 5. Cancelled/Expired: Terminated
 *
 * @see App\Models\Subscription
 * @see App\Models\Customer
 * @see App\Models\Delivery
 */
class SubscriptionPolicy
{
    /**
     * Determine if the user can view subscriptions list
     *
     * Authorized Roles:
     * - Portal Owner: System-wide subscription visibility
     * - Business Owner: All subscriptions in their business
     * - Manager: Subscriptions in their branch
     * - Accountant: View for billing and invoicing
     * - Counter Staff: Read-only access for customer service
     *
     * @param  User  $user  The authenticated user
     * @return bool True if user can view subscriptions list
     */
    public function viewAny(User $user): bool
    {
        // Business Owner, Manager, Accountant can view all subscriptions
        // Counter Staff and Delivery Staff can view subscriptions (read-only)
        return $user->hasAnyRole(['business_owner', 'manager', 'accountant', 'counter_staff', 'delivery_staff', 'portal_owner']);
    }

    /**
     * Determine if the user can view the subscription
     */
    public function view(User $user, Subscription $subscription): bool
    {
        // Business Owner can view all subscriptions
        if ($this->canManage($user, $subscription)) {
            return true;
        }

        // Others can only view subscriptions from their branch
        return $user->branch_id === $subscription->branch_id;
    }

    /**
     * Determine if the user can create subscriptions
     */
    public function create(User $user): bool
    {
        return $user->hasAnyRole(['business_owner', 'manager', 'portal_owner']);
    }

    /**
     * Determine if the user can update the subscription
     */
    public function update(User $user, Subscription $subscription): bool
    {
        // Business Owner can update all subscriptions
        if ($this->canManage($user, $subscription)) {
            return true;
        }

        // Managers can only update subscriptions from their branch
        if ($user->hasRole('manager')) {
            return $user->branch_id === $subscription->branch_id;
        }

        return false;
    }

    /**
     * Determine if the user can delete/cancel the subscription
     */
    public function delete(User $user, Subscription $subscription): bool
    {
        // Business Owner can cancel all subscriptions
        if ($this->canManage($user, $subscription)) {
            return true;
        }

        // Managers can only cancel subscriptions from their branch
        if ($user->hasRole('manager')) {
            return $user->branch_id === $subscription->branch_id;
        }

        return false;
    }

    /**
     * Determine if the user can pause subscription
     *
     * Pausing temporarily stops delivery generation without cancelling.
     * Useful for customer vacations, temporary holds.
     *
     * @param  User  $user  The authenticated user
     * @param  Subscription  $subscription  The subscription being paused
     * @return bool True if user can pause this subscription
     */
    public function pause(User $user, Subscription $subscription): bool
    {
        // Business Owner can pause all subscriptions
        if ($this->canManage($user, $subscription)) {
            return true;
        }

        // Managers can only pause subscriptions from their branch
        if ($user->hasRole('manager')) {
            return $user->branch_id === $subscription->branch_id;
        }

        return false;
    }

    /**
     * Determine if the user can resume the subscription
     */
    public function resume(User $user, Subscription $subscription): bool
    {
        // Business Owner can resume all subscriptions
        if ($this->canManage($user, $subscription)) {
            return true;
        }

        // Managers can only resume subscriptions from their branch
        if ($user->hasRole('manager')) {
            return $user->branch_id === $subscription->branch_id;
        }

        return false;
    }

    /**
     * Determine if the user can modify alternate deliveries
     */
    public function manageAlternateDeliveries(User $user, Subscription $subscription): bool
    {
        // Business Owner can manage alternate deliveries for all subscriptions
        if ($this->canManage($user, $subscription)) {
            return true;
        }

        // Managers can only manage alternate deliveries for subscriptions in their branch
        if ($user->hasRole('manager')) {
            return $user->branch_id === $subscription->branch_id;
        }

        return false;
    }

    /**
     * Determine if the user can view subscription history
     */
    public function viewHistory(User $user, Subscription $subscription): bool
    {
        // Business Owner can view all subscription history
        if ($this->canManage($user, $subscription)) {
            return true;
        }

        // Manager and Accountant can view history for subscriptions in their branch
        if ($user->hasAnyRole(['manager', 'accountant'])) {
            return $user->branch_id === $subscription->branch_id;
        }

        return false;
    }

    /**
     * Portal owners manage any subscription; business owners are restricted to
     * subscriptions of their own business (audit C3).
     */
    private function canManage(User $user, Subscription $subscription): bool
    {
        if ($user->hasRole('portal_owner')) {
            return true;
        }

        if ($user->hasRole('business_owner')) {
            return $subscription->business_id === $user->business_id;
        }

        return false;
    }
}
