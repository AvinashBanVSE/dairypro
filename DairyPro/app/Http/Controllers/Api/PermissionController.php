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
        $permissionMap = config("permissions.resources.{$resource}.actions", []);

        $permissions = [];
        foreach ($permissionMap as $action => $label) {
            $permissions[] = [
                'resource' => $resource,
                'action' => $action,
                'label' => $label,
                'permission_string' => "{$resource}.{$action}",
            ];
        }

        return $this->successResponse([
            'resource' => $resource,
            'permissions' => $permissions,
        ]);
    }

    /**
     * Get all available resources
     */
    public function getAvailableResources(): JsonResponse
    {
        $resources = [];
        foreach (config('permissions.resources', []) as $key => $meta) {
            $resources[] = ['key' => $key, 'label' => $meta['label']];
        }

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
