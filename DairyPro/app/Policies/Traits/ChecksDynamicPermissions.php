<?php

namespace App\Policies\Traits;

use App\Models\User;

trait ChecksDynamicPermissions
{
    /**
     * Check if user has permission through roles OR explicit permission grant
     * This combines static role-based permissions with dynamic database permissions
     * 
     * Priority:
     * 1. Explicit DENIAL always wins (overrides everything)
     * 2. Explicit GRANT (user-specific permission)
     * 3. Role-based permission (static policy logic)
     * 
     * @param User $user
     * @param string $resource Model name (e.g., 'product', 'invoice', 'subscription')
     * @param string $action Action name (e.g., 'create', 'update', 'delete', 'view')
     * @param array $allowedRoles Roles that have this permission by default
     * @param callable|null $additionalCheck Optional additional business logic check
     * @return bool
     */
    protected function checkPermission(
        User $user,
        string $resource,
        string $action,
        array $allowedRoles = [],
        ?callable $additionalCheck = null
    ): bool {
        // Step 1: Check for explicit denial (highest priority - always enforced)
        if ($user->isPermissionDenied($resource, $action)) {
            return false;
        }

        // Step 2: Check for explicit permission grant (overrides role restrictions)
        if ($user->hasPermission($resource, $action)) {
            // If there's additional business logic, check it
            if ($additionalCheck !== null) {
                return $additionalCheck($user);
            }
            return true;
        }

        // Step 3: Fall back to role-based permissions
        if (!empty($allowedRoles)) {
            $hasRole = $user->hasAnyRole($allowedRoles);
            
            // If user has the role, check additional business logic if provided
            if ($hasRole && $additionalCheck !== null) {
                return $additionalCheck($user);
            }
            
            return $hasRole;
        }

        // No permission found
        return false;
    }

    /**
     * Check if user can perform action on specific model instance
     * Includes branch-scoping logic
     * 
     * @param User $user
     * @param mixed $model The model instance
     * @param string $resource Model name
     * @param string $action Action name
     * @param array $allowedRoles Roles that have this permission
     * @param bool $checkBranch Whether to enforce branch-level scoping
     * @return bool
     */
    protected function checkModelPermission(
        User $user,
        $model,
        string $resource,
        string $action,
        array $allowedRoles = [],
        bool $checkBranch = true
    ): bool {
        // Step 1: Check for explicit denial
        if ($user->isPermissionDenied($resource, $action)) {
            return false;
        }

        // Step 2: Check for explicit permission grant
        if ($user->hasPermission($resource, $action)) {
            // Still enforce branch-level scoping for granted permissions (unless business owner)
            if ($checkBranch && !$user->hasRole('business_owner') && !$user->hasRole('portal_owner')) {
                if (isset($model->branch_id)) {
                    return $user->branch_id === $model->branch_id;
                }
            }
            return true;
        }

        // Step 3: Role-based check with branch scoping
        if (!empty($allowedRoles) && $user->hasAnyRole($allowedRoles)) {
            // Business Owner and Portal Owner can access all branches
            if ($user->hasRole('business_owner') || $user->hasRole('portal_owner')) {
                return true;
            }

            // Check branch-level scoping for other roles
            if ($checkBranch && isset($model->branch_id)) {
                return $user->branch_id === $model->branch_id;
            }

            return true;
        }

        return false;
    }

    /**
     * Get all available permissions for a resource
     * This can be used to populate permission management UI
     * 
     * @param string $resource
     * @return array
     */
    protected function getAvailablePermissions(string $resource): array
    {
        // Define available actions per resource type
        $commonActions = ['viewAny', 'view', 'create', 'update', 'delete'];
        
        $resourceSpecificActions = [
            'product' => ['setPrice', 'viewPriceHistory', 'toggleActive', 'viewHistory'],
            'subscription' => ['pause', 'resume', 'manageAlternateDeliveries', 'viewHistory'],
            'counter_sale' => ['void', 'viewDailySummary', 'viewStaffPerformance', 'processPayment'],
            'invoice' => ['send', 'download', 'markAsPaid', 'viewFinancialData'],
            'payment' => ['refund', 'viewSensitiveData', 'downloadReceipt', 'verify', 'reconcile'],
            'user' => ['assignRoles', 'createInBranch'],
            'customer' => ['viewLedger', 'recordPayment'],
            'delivery' => ['assign', 'updateStatus'],
            'inventory' => ['addStock', 'adjustStock', 'viewMovements', 'viewAlerts'],
        ];

        $actions = array_merge(
            $commonActions,
            $resourceSpecificActions[$resource] ?? []
        );

        return array_map(function($action) use ($resource) {
            return [
                'resource' => $resource,
                'action' => $action,
                'permission' => "{$resource}.{$action}",
                'label' => $this->getActionLabel($action),
            ];
        }, $actions);
    }

    /**
     * Get human-readable label for an action
     * 
     * @param string $action
     * @return string
     */
    private function getActionLabel(string $action): string
    {
        $labels = [
            'viewAny' => 'View All',
            'view' => 'View Details',
            'create' => 'Create',
            'update' => 'Update',
            'delete' => 'Delete',
            'setPrice' => 'Set Price',
            'viewPriceHistory' => 'View Price History',
            'toggleActive' => 'Activate/Deactivate',
            'viewHistory' => 'View History',
            'pause' => 'Pause',
            'resume' => 'Resume',
            'manageAlternateDeliveries' => 'Manage Alternate Deliveries',
            'void' => 'Void/Cancel',
            'viewDailySummary' => 'View Daily Summary',
            'viewStaffPerformance' => 'View Staff Performance',
            'processPayment' => 'Process Payment',
            'send' => 'Send',
            'download' => 'Download',
            'markAsPaid' => 'Mark as Paid',
            'viewFinancialData' => 'View Financial Data',
            'refund' => 'Process Refund',
            'viewSensitiveData' => 'View Sensitive Data',
            'downloadReceipt' => 'Download Receipt',
            'verify' => 'Verify',
            'reconcile' => 'Reconcile',
            'assignRoles' => 'Assign Roles',
            'createInBranch' => 'Create in Branch',
            'viewLedger' => 'View Ledger',
            'recordPayment' => 'Record Payment',
            'assign' => 'Assign',
            'updateStatus' => 'Update Status',
            'addStock' => 'Add Stock',
            'adjustStock' => 'Adjust Stock',
            'viewMovements' => 'View Movements',
            'viewAlerts' => 'View Alerts',
        ];

        return $labels[$action] ?? ucwords(str_replace('_', ' ', $action));
    }
}
