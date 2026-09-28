<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Traits\ApiResponse;
use App\Models\User;
use App\Models\UserPermission;
use Illuminate\Http\Request;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Facades\DB;

class PermissionController extends Controller
{
    use ApiResponse;
    /**
     * Get all permissions for a specific user
     */
    public function getUserPermissions(User $user): JsonResponse
    {
        // Only Business Owner and Portal Owner can view user permissions
        $this->authorize('view', $user);

        $permissions = $user->permissions()
            ->with('grantedBy:id,name')
            ->get()
            ->map(function ($permission) {
                return [
                    'id' => $permission->id,
                    'resource' => $permission->resource,
                    'action' => $permission->action,
                    'permission' => $permission->permission, // 'granted' or 'denied'
                    'permission_string' => "{$permission->resource}.{$permission->action}",
                    'granted_by' => $permission->grantedBy ? [
                        'id' => $permission->grantedBy->id,
                        'name' => $permission->grantedBy->name,
                    ] : null,
                    'created_at' => $permission->created_at,
                ];
            });

        return $this->successResponse([
            'user' => [
                'id' => $user->id,
                'name' => $user->name,
                'email' => $user->email,
            ],
            'permissions' => $permissions,
            'roles' => $user->roles->pluck('role'),
        ]);
    }

    /**
     * Grant a permission to a user
     */
    public function grantPermission(Request $request, User $user): JsonResponse
    {
        // Use proper authorization through UserPolicy
        $this->authorize('assignRoles', User::class);

        $validator = Validator::make($request->all(), [
            'resource' => 'required|string|max:100',
            'action' => 'required|string|max:50',
        ]);

        if ($validator->fails()) {
            return $this->validationErrorResponse($validator->errors()->toArray());
        }

        try {
            // Remove any existing denial for this permission
            UserPermission::revoke($user->id, 'denied', $request->resource, $request->action);
            
            // Grant the permission
            UserPermission::grant(
                $user->id,
                'granted',
                $request->resource,
                $request->action,
                $request->user()->id
            );

            return $this->successResponse([
                'user' => $user->only(['id', 'name', 'email']),
                'permission' => [
                    'resource' => $request->resource,
                    'action' => $request->action,
                    'permission_string' => "{$request->resource}.{$request->action}",
                ],
            ], "Permission '{$request->resource}.{$request->action}' granted to {$user->name}");
        } catch (\Exception $e) {
            return $this->serverErrorResponse('Failed to grant permission: ' . $e->getMessage());
        }
    }

    /**
     * Revoke a permission from a user
     */
    public function revokePermission(Request $request, User $user): JsonResponse
    {
        // Use proper authorization through UserPolicy
        $this->authorize('assignRoles', User::class);

        $validator = Validator::make($request->all(), [
            'resource' => 'required|string|max:100',
            'action' => 'required|string|max:50',
        ]);

        if ($validator->fails()) {
            return $this->validationErrorResponse($validator->errors()->toArray());
        }

        try {
            $revoked = UserPermission::revoke($user->id, 'granted', $request->resource, $request->action);

            if ($revoked) {
                return $this->successResponse(null, "Permission '{$request->resource}.{$request->action}' revoked from {$user->name}");
            } else {
                return $this->notFoundResponse("Permission not found or already revoked");
            }
        } catch (\Exception $e) {
            return $this->serverErrorResponse('Failed to revoke permission: ' . $e->getMessage());
        }
    }

    /**
     * Deny a permission explicitly (overrides role-based access)
     */
    public function denyPermission(Request $request, User $user): JsonResponse
    {
        // Use proper authorization through UserPolicy
        $this->authorize('assignRoles', User::class);

        $validator = Validator::make($request->all(), [
            'resource' => 'required|string|max:100',
            'action' => 'required|string|max:50',
        ]);

        if ($validator->fails()) {
            return $this->validationErrorResponse($validator->errors()->toArray());
        }

        try {
            // Remove any existing grant first
            UserPermission::revoke($user->id, 'granted', $request->resource, $request->action);
            
            // Add explicit denial
            UserPermission::grant(
                $user->id,
                'denied',
                $request->resource,
                $request->action,
                $request->user()->id
            );

            return $this->successResponse([
                'user' => $user->only(['id', 'name', 'email']),
                'permission' => [
                    'resource' => $request->resource,
                    'action' => $request->action,
                    'permission_string' => "{$request->resource}.{$request->action}",
                    'type' => 'denied',
                ],
            ], "Permission '{$request->resource}.{$request->action}' explicitly denied for {$user->name}");
        } catch (\Exception $e) {
            return $this->serverErrorResponse('Failed to deny permission: ' . $e->getMessage());
        }
    }

    /**
     * Clear a permission denial (removes explicit denial)
     */
    public function clearDenial(Request $request, User $user): JsonResponse
    {
        // Use proper authorization through UserPolicy
        $this->authorize('assignRoles', User::class);

        $validator = Validator::make($request->all(), [
            'resource' => 'required|string|max:100',
            'action' => 'required|string|max:50',
        ]);

        if ($validator->fails()) {
            return $this->validationErrorResponse($validator->errors()->toArray());
        }

        try {
            $cleared = UserPermission::revoke($user->id, 'denied', $request->resource, $request->action);

            if ($cleared) {
                return $this->successResponse(null, "Permission denial cleared for '{$request->resource}.{$request->action}'");
            } else {
                return $this->notFoundResponse("No denial found for this permission");
            }
        } catch (\Exception $e) {
            return $this->serverErrorResponse('Failed to clear denial: ' . $e->getMessage());
        }
    }

    /**
     * Get all available permissions for a resource
     */
    public function getAvailablePermissions(string $resource): JsonResponse
    {
        // Define all available permissions by resource
        $availablePermissions = [
            'product' => [
                ['action' => 'viewAny', 'label' => 'View All Products'],
                ['action' => 'view', 'label' => 'View Product Details'],
                ['action' => 'create', 'label' => 'Create Product'],
                ['action' => 'update', 'label' => 'Update Product'],
                ['action' => 'delete', 'label' => 'Delete Product'],
                ['action' => 'setPrice', 'label' => 'Set Product Price'],
                ['action' => 'viewPriceHistory', 'label' => 'View Price History'],
                ['action' => 'viewHistory', 'label' => 'View Product History'],
                ['action' => 'toggleActive', 'label' => 'Activate/Deactivate Product'],
            ],
            'subscription' => [
                ['action' => 'viewAny', 'label' => 'View All Subscriptions'],
                ['action' => 'view', 'label' => 'View Subscription Details'],
                ['action' => 'create', 'label' => 'Create Subscription'],
                ['action' => 'update', 'label' => 'Update Subscription'],
                ['action' => 'delete', 'label' => 'Delete Subscription'],
                ['action' => 'pause', 'label' => 'Pause Subscription'],
                ['action' => 'resume', 'label' => 'Resume Subscription'],
                ['action' => 'manageAlternateDeliveries', 'label' => 'Manage Alternate Deliveries'],
                ['action' => 'viewHistory', 'label' => 'View Subscription History'],
            ],
            'counter_sale' => [
                ['action' => 'viewAny', 'label' => 'View All Counter Sales'],
                ['action' => 'view', 'label' => 'View Counter Sale Details'],
                ['action' => 'create', 'label' => 'Create Counter Sale'],
                ['action' => 'update', 'label' => 'Update Counter Sale'],
                ['action' => 'void', 'label' => 'Void Counter Sale'],
                ['action' => 'viewDailySummary', 'label' => 'View Daily Summary'],
                ['action' => 'viewStaffPerformance', 'label' => 'View Staff Performance'],
                ['action' => 'processPayment', 'label' => 'Process Payment'],
            ],
            'invoice' => [
                ['action' => 'viewAny', 'label' => 'View All Invoices'],
                ['action' => 'view', 'label' => 'View Invoice Details'],
                ['action' => 'create', 'label' => 'Create Invoice'],
                ['action' => 'update', 'label' => 'Update Invoice'],
                ['action' => 'delete', 'label' => 'Delete Invoice'],
                ['action' => 'send', 'label' => 'Send Invoice'],
                ['action' => 'download', 'label' => 'Download Invoice'],
                ['action' => 'markAsPaid', 'label' => 'Mark Invoice as Paid'],
                ['action' => 'viewFinancialData', 'label' => 'View Financial Data'],
            ],
            'payment' => [
                ['action' => 'viewAny', 'label' => 'View All Payments'],
                ['action' => 'view', 'label' => 'View Payment Details'],
                ['action' => 'create', 'label' => 'Create Payment'],
                ['action' => 'update', 'label' => 'Update Payment'],
                ['action' => 'delete', 'label' => 'Delete Payment'],
                ['action' => 'refund', 'label' => 'Process Refund'],
                ['action' => 'viewSensitiveData', 'label' => 'View Sensitive Data'],
                ['action' => 'downloadReceipt', 'label' => 'Download Receipt'],
                ['action' => 'verify', 'label' => 'Verify Payment'],
                ['action' => 'reconcile', 'label' => 'Reconcile Payments'],
            ],
            'user' => [
                ['action' => 'viewAny', 'label' => 'View All Users'],
                ['action' => 'view', 'label' => 'View User Details'],
                ['action' => 'create', 'label' => 'Create User'],
                ['action' => 'update', 'label' => 'Update User'],
                ['action' => 'delete', 'label' => 'Delete User'],
                ['action' => 'assignRoles', 'label' => 'Assign Roles'],
            ],
            'customer' => [
                ['action' => 'viewAny', 'label' => 'View All Customers'],
                ['action' => 'view', 'label' => 'View Customer Details'],
                ['action' => 'create', 'label' => 'Create Customer'],
                ['action' => 'update', 'label' => 'Update Customer'],
                ['action' => 'delete', 'label' => 'Delete Customer'],
                ['action' => 'viewLedger', 'label' => 'View Customer Ledger'],
            ],
        ];

        $permissions = $availablePermissions[$resource] ?? [];

        return $this->successResponse([
            'resource' => $resource,
            'permissions' => array_map(function($permission) use ($resource) {
                return [
                    'resource' => $resource,
                    'action' => $permission['action'],
                    'label' => $permission['label'],
                    'permission_string' => "{$resource}.{$permission['action']}",
                ];
            }, $permissions),
        ]);
    }

    /**
     * Get all available resources
     */
    public function getAvailableResources(): JsonResponse
    {
        $resources = [
            ['key' => 'product', 'label' => 'Products'],
            ['key' => 'subscription', 'label' => 'Subscriptions'],
            ['key' => 'counter_sale', 'label' => 'Counter Sales (POS)'],
            ['key' => 'invoice', 'label' => 'Invoices'],
            ['key' => 'payment', 'label' => 'Payments'],
            ['key' => 'user', 'label' => 'Users'],
            ['key' => 'customer', 'label' => 'Customers'],
            ['key' => 'delivery', 'label' => 'Deliveries'],
            ['key' => 'inventory', 'label' => 'Inventory'],
            ['key' => 'branch', 'label' => 'Branches'],
            ['key' => 'supplier', 'label' => 'Suppliers'],
        ];

        return $this->successResponse([
            'resources' => $resources,
        ]);
    }

    /**
     * Bulk grant permissions to a user
     */
    public function bulkGrantPermissions(Request $request, User $user): JsonResponse
    {
        // Use proper authorization through UserPolicy
        $this->authorize('assignRoles', User::class);

        $validator = Validator::make($request->all(), [
            'permissions' => 'required|array|min:1',
            'permissions.*.resource' => 'required|string|max:100',
            'permissions.*.action' => 'required|string|max:50',
        ]);

        if ($validator->fails()) {
            return $this->validationErrorResponse($validator->errors()->toArray());
        }

        try {
            DB::beginTransaction();

            $grantedCount = 0;
            foreach ($request->permissions as $permission) {
                UserPermission::grant(
                    $user->id,
                    'granted',
                    $permission['resource'],
                    $permission['action'],
                    $request->user()->id
                );
                $grantedCount++;
            }

            DB::commit();

            return $this->successResponse([
                'user' => $user->only(['id', 'name', 'email']),
                'granted_count' => $grantedCount,
            ], "{$grantedCount} permissions granted to {$user->name}");
        } catch (\Exception $e) {
            DB::rollBack();
            return $this->serverErrorResponse('Failed to grant permissions: ' . $e->getMessage());
        }
    }
}
