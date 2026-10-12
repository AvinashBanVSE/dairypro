<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Traits\ApiResponse;
use App\Models\Branch;
use App\Models\User;
use Illuminate\Foundation\Auth\Access\AuthorizesRequests;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Validator;

/**
 * UserController - User management and role assignment
 *
 * Manages system users with role-based access control (RBAC) and privilege hierarchy enforcement.
 * CRITICAL for security - prevents privilege escalation, enforces organizational boundaries,
 * and maintains data integrity across the multi-tenant system.
 *
 * Role Hierarchy (Highest to Lowest Privilege):
 * 1. Portal Owner: System administrator with unrestricted access across all businesses
 * 2. Business Owner: Business administrator with access to all branches in their business
 * 3. Manager: Branch manager with operational control over their branch
 * 4. Accountant: Financial role with access to accounting and billing functions
 * 5. Delivery Staff: Operations role for delivery management
 * 6. Counter Staff: Sales role for POS/counter operations
 *
 * Authorization Principles:
 * Tier 1 - Global Access:
 *   Portal Owner: Can view/manage all users across all businesses and branches
 *   Context Switching: Portal owners can filter by business/branch context
 *   No Restrictions: Can assign any role including portal_owner
 *
 * Tier 2 - Business Scope:
 *   Business Owner: Can view/manage users within their business only
 *   Branch Filtering: Can filter users by branch within their business
 *   Role Assignment: Can assign all roles except portal_owner
 *   Restriction: Cannot view/manage users from other businesses
 *
 * Tier 3 - Branch Scope:
 *   Manager: Can view/manage users in their branch with lower privileges
 *   Cannot View: Portal owners, business owners, other managers
 *   Cannot Assign Roles: Limited to viewing, not role assignment
 *
 * Privilege Escalation Prevention:
 * - Users cannot view users with higher or equal privileges
 * - Users cannot assign roles higher than their own
 * - Role assignment restricted to portal owners and business owners only
 * - Portal owner role can only be assigned by portal owners
 * - Business owner and portal owner roles must be exclusive (no multi-role)
 *
 * Role Assignment Rules:
 * 1. Only Portal Owners and Business Owners can assign roles
 * 2. Portal Owner role: Only portal owners can assign this
 * 3. Business Owner role: Must be exclusive (cannot have other roles)
 * 4. Portal Owner role: Must be exclusive (cannot have other roles)
 * 5. Other roles: Can be combined (e.g., manager + accountant)
 *
 * Multi-Tenancy:
 * - Business Isolation: business_id comparison prevents cross-business access
 * - Branch Isolation: branch_id comparison enforces branch boundaries
 * - Portal Owner Context: Supports business/branch context filtering
 * - User Creation: Automatically inherits business_id from branch
 * - Branch Transfer: Requires permission check (prevents unauthorized moves)
 *
 * Security Features:
 * - Current User Exclusion: Users cannot modify themselves via this controller
 * - Privilege Filtering: Query-level filtering prevents viewing higher-privileged users
 * - Role Validation: Server-side validation of role assignment permissions
 * - Branch Validation: Ensures users can only be assigned to valid branches
 * - Password Hashing: Bcrypt hashing for password security
 *
 * User Statistics:
 * - Access Control: Only portal owners and business owners can view statistics
 * - Scoped Counting: Statistics filtered by user's access level
 * - Role Distribution: Breakdown of users by role (respecting privilege hierarchy)
 * - Active/Inactive Counts: User status tracking
 * - Context-Aware: Statistics reflect current portal context (for portal owners)
 *
 * Delivery Staff Management:
 * - Specialized Endpoint: Get delivery staff with statistics
 * - Delivery Counts: Total, pending, assigned, completed deliveries
 * - Branch Filtering: Can filter by branch for assignment purposes
 * - Active Status: Only active delivery staff returned
 * - Performance Metrics: Useful for workload balancing
 *
 * Business Rules:
 * - Users must be assigned to an active branch
 * - Phone numbers must be unique across the system
 * - Email addresses must be unique if provided (nullable)
 * - Password minimum length: 8 characters
 * - User deletion: Soft delete (sets deleted_at timestamp)
 * - Last login tracking: Updated on successful authentication
 *
 * Integration Points:
 * - Authentication System: User login and session management
 * - Authorization System: Policy-based access control
 * - Delivery System: Delivery assignment to delivery staff
 * - Branch System: Branch assignment and context
 * - Audit System: User activity tracking and history
 *
 * @see App\Models\User
 * @see App\Models\UserRole
 * @see App\Models\Branch
 * @see App\Policies\UserPolicy
 */
class UserController extends Controller
{
    use ApiResponse, AuthorizesRequests;

    /**
     * Display a listing of users
     *
     * Retrieves paginated list of users with intelligent filtering based on role hierarchy,
     * multi-tenancy scope, and privilege escalation prevention.
     * CRITICAL for security - implements multiple layers of access control.
     *
     * Authorization:
     * - Portal Owner: Can view all users across all businesses (with context filtering)
     * - Business Owner: Can view all users in their business
     * - Manager: Can view users in their branch (excluding higher privilege roles)
     * - Policy Check: UserPolicy::viewAny()
     *
     * Multi-Tenancy Scoping:
     * 1. Portal Owner Context:
     *    - Portal Mode: No filtering (all users visible)
     *    - Business Mode: Filtered by portal_business_context attribute
     *    - Branch Mode: Filtered by portal_branch_context attribute
     *    - Supports dynamic context switching via middleware
     *
     * 2. Business Owner Scope:
     *    - Filtered by business_id === user.business_id
     *    - Can see users across all branches in their business
     *    - Cannot see users from other businesses
     *
     * 3. Branch Staff Scope:
     *    - Filtered by branch_id === user.branch_id
     *    - Can only see users in their assigned branch
     *    - Additional privilege filtering applied
     *
     * Privilege Escalation Prevention:
     * - Portal Owners/Business Owners: No filtering (can see all roles in scope)
     * - Managers: Cannot see portal_owner, business_owner, other managers
     * - Accountants: Cannot see roles above accountant level
     * - Delivery Staff: Cannot see roles above delivery_staff level
     * - Counter Staff: Cannot see any management/staff roles
     * - Prevents lower-privileged users from viewing higher-privileged accounts
     *
     * Query Parameters:
     *
     * @queryParam search string Search by name, phone, or email (case-insensitive LIKE)
     * @queryParam role string Filter by specific role (portal_owner, business_owner, etc.)
     * @queryParam is_active boolean Filter by active status
     * @queryParam branch_id uuid Filter by branch (portal owners and business owners only)
     * @queryParam per_page integer Pagination size (default: 15, max depends on query)
     *
     * Security Features:
     * - Current user excluded from results (prevents self-modification)
     * - Role-based query filtering at database level
     * - Multi-layer authorization (policy + query scoping + privilege filtering)
     * - Prevents horizontal privilege escalation (accessing same-level users improperly)
     * - Prevents vertical privilege escalation (viewing higher-privileged users)
     *
     * Response Data:
     * - Paginated user collection with relationships:
     *   - business: Business details (id, name, code)
     *   - branch: Branch details (id, name, code)
     *   - roles: Array of assigned roles
     * - Pagination meta: current_page, last_page, per_page, total
     *
     * Use Cases:
     * - User management interface
     * - User search and filtering
     * - Role-based user listing
     * - Branch/business user overview
     * - Delivery staff assignment selection
     *
     * @param  Request  $request  HTTP request with optional filters
     * @return JsonResponse Paginated user collection
     */
    public function index(Request $request): JsonResponse
    {
        $this->authorize('viewAny', User::class);

        $query = User::with(['business', 'branch', 'roles']);
        $currentUser = $request->user();

        // Business-level scoping
        if ($currentUser->hasRole('portal_owner')) {
            // Portal Owners can see all users across all businesses
            // Apply context filtering based on portal owner context
            $businessId = $request->attributes->get('portal_business_context');
            $branchId = $request->attributes->get('portal_branch_context');

            // Only apply filtering if we have valid IDs
            if (! empty($branchId) && $branchId !== null) {
                // Branch Mode: Show only users from the selected branch
                $query->where('branch_id', $branchId);
            } elseif (! empty($businessId) && $businessId !== null) {
                // Business Mode: Show users from the selected business
                $query->where('business_id', $businessId);
            }
            // Portal Mode: No additional filtering (show all users)
        } elseif ($currentUser->hasRole('business_owner')) {
            // Business Owners can see all users in their business
            $query->where('business_id', $currentUser->business_id);
        } else {
            // Other roles see only users in their branch
            $query->where('branch_id', $currentUser->branch_id);
        }

        // Search functionality
        if ($request->has('search')) {
            $search = $request->get('search');
            $query->where(function ($q) use ($search) {
                $q->where('name', 'like', "%{$search}%")
                    ->orWhere('phone', 'like', "%{$search}%")
                    ->orWhere('email', 'like', "%{$search}%");
            });
        }

        // Role filtering
        if ($request->has('role')) {
            $role = $request->get('role');
            $query->whereHas('roles', function ($q) use ($role) {
                $q->where('role', $role);
            });
        }

        // Status filtering
        if ($request->has('is_active')) {
            $query->where('is_active', $request->boolean('is_active'));
        }

        // Branch filtering (for business owners and portal owners)
        if ($request->has('branch_id') && ! empty($request->get('branch_id')) && $currentUser->hasAnyRole(['business_owner', 'portal_owner'])) {
            $query->where('branch_id', $request->get('branch_id'));
        }

        // Role-based security filtering (prevent privilege escalation)
        // Check for highest privilege roles first
        if ($currentUser->hasRole('portal_owner') || $currentUser->hasRole('business_owner')) {
            // Portal owners and business owners can see all users in their scope (no additional filtering needed)
            // Skip all role-based filtering for portal owners and business owners
        } elseif ($currentUser->hasRole('manager')) {
            // Managers can only see users with equal or lower privileges
            // They cannot see portal owners, business owners, or other managers
            $query->whereDoesntHave('roles', function ($q) {
                $q->whereIn('role', ['portal_owner', 'business_owner', 'manager']);
            });
        } elseif ($currentUser->hasRole('accountant')) {
            // Accountants can only see users with lower privileges
            // They cannot see portal owners, business owners, managers, or other accountants
            $query->whereDoesntHave('roles', function ($q) {
                $q->whereIn('role', ['portal_owner', 'business_owner', 'manager', 'accountant']);
            });
        } elseif ($currentUser->hasRole('delivery_staff')) {
            // Delivery staff can only see users with lower privileges
            // They cannot see portal owners, business owners, managers, accountants, or other delivery staff
            $query->whereDoesntHave('roles', function ($q) {
                $q->whereIn('role', ['portal_owner', 'business_owner', 'manager', 'accountant', 'delivery_staff']);
            });
        } elseif ($currentUser->hasRole('counter_staff')) {
            // Counter staff can only see users with lower privileges
            // They cannot see portal owners, business owners, managers, accountants, delivery_staff, or other counter staff
            $query->whereDoesntHave('roles', function ($q) {
                $q->whereIn('role', ['portal_owner', 'business_owner', 'manager', 'accountant', 'delivery_staff', 'counter_staff']);
            });
        }
        // Portal Owners and Business Owners can see all users in their scope (no additional filtering needed)

        // Exclude current user from the list (security measure)
        $query->where('id', '!=', $request->user()->id);

        $users = $query->paginate($request->get('per_page', 15));

        return $this->paginatedResponse($users, 'Users retrieved successfully');
    }

    /**
     * Store a newly created user
     *
     * Creates new user with role assignment and branch allocation.
     * CRITICAL security operation - implements strict role assignment validation
     * to prevent privilege escalation during user creation.
     *
     * Authorization:
     * - Portal Owner: Can create users with any role (including portal_owner)
     * - Business Owner: Can create users with any role except portal_owner
     * - Manager: Cannot create users (must use business owner/portal owner)
     * - Policy Check: UserPolicy::create()
     * - Additional Check: UserPolicy::createInBranch($branchId)
     * - Additional Check: UserPolicy::assignRoles()
     *
     * Validation Rules:
     * - name: Required, max 255 characters
     * - email: Optional, must be unique globally, valid email format
     * - phone: Required, must be unique globally (primary identifier)
     * - password: Required, minimum 8 characters (will be bcrypt hashed)
     * - branch_id: Required, must exist in branches table
     * - roles: Required array, minimum 1 role
     * - roles.*: Must be valid role enum (business_owner, manager, accountant, delivery_staff, counter_staff)
     * - is_active: Optional boolean, default true
     *
     * Role Assignment Restrictions:
     * 1. Only Portal Owners and Business Owners can assign roles (enforced via policy)
     * 2. Portal Owner role:
     *    - Can ONLY be assigned by portal owners
     *    - Business owners cannot create portal owners
     * 3. Business Owner role:
     *    - Must be EXCLUSIVE (cannot have other roles)
     *    - Validates count($roles) === 1 if business_owner included
     * 4. Portal Owner role:
     *    - Must be EXCLUSIVE (cannot have other roles)
     *    - Validates count($roles) === 1 if portal_owner included
     * 5. Other roles:
     *    - Can be combined (e.g., manager + accountant)
     *    - No exclusivity restrictions
     *
     * Multi-Tenancy:
     * - business_id derived from selected branch (branch.business_id)
     * - Fallback: Uses creator's business_id if branch lookup fails
     * - User automatically assigned to specified branch
     * - Cannot create users in other businesses' branches
     *
     * Security Features:
     * - Password automatically hashed using bcrypt (Hash::make)
     * - Phone uniqueness prevents duplicate accounts
     * - Email uniqueness if provided (nullable)
     * - Branch permission validation before creation
     * - Role assignment permission validation
     * - Exclusive role validation for privileged roles
     * - Transaction wrapped (rollback on failure)
     *
     * Database Transaction:
     * - Begins transaction before user creation
     * - Creates user record
     * - Inserts role records in user_roles table
     * - Commits if all succeed
     * - Rolls back if any step fails
     * - Ensures atomic operation (all or nothing)
     *
     * Response Data:
     * - Created user with relationships:
     *   - id, name, phone, email, is_active
     *   - business: id, business_name, business_code
     *   - branch: id, name, code
     *   - roles: Array of assigned role names
     *   - created_at timestamp
     *
     * Use Cases:
     * - Adding new staff members
     * - Creating delivery personnel
     * - Setting up branch managers
     * - Onboarding accountants
     * - Adding business owners (by portal owners)
     *
     * @param  Request  $request  HTTP request with user data
     * @return JsonResponse Created user with relationships
     */
    public function store(Request $request): JsonResponse
    {
        $this->authorize('create', User::class);

        $validator = Validator::make($request->all(), [
            'name' => 'required|string|max:255',
            'email' => 'nullable|email|unique:users,email',
            'phone' => 'required|string|unique:users,phone',
            'password' => 'required|string|min:8',
            'branch_id' => 'required|exists:branches,id',
            'roles' => 'required|array|min:1',
            'roles.*' => 'in:business_owner,manager,accountant,delivery_staff,counter_staff',
            'is_active' => 'boolean',
        ]);

        if ($validator->fails()) {
            return $this->validationErrorResponse($validator->errors()->toArray());
        }

        // Check branch permissions
        if (! $request->user()->can('createInBranch', [User::class, $request->branch_id])) {
            return $this->forbiddenResponse('You do not have permission to create users in this branch.');
        }

        // Role assignment restrictions - ONLY Portal Owner and Business Owner can assign roles
        $user = $request->user();
        $requestedRoles = $request->get('roles', []);

        // Check if user has permission to assign roles
        if (! $user->can('assignRoles', User::class)) {
            return $this->forbiddenResponse('You do not have permission to assign roles. Only Portal Owners and Business Owners can assign roles to users.');
        }

        // Only Portal Owners can assign portal_owner roles
        if (in_array('portal_owner', $requestedRoles) && ! $user->hasRole('portal_owner')) {
            return $this->forbiddenResponse('Only Portal Owners can assign portal_owner roles.');
        }

        // Business Owner and Portal Owner must be exclusive roles (no other roles allowed)
        if (in_array('business_owner', $requestedRoles) && count($requestedRoles) > 1) {
            return $this->validationErrorResponse([], 'Business Owner must be the only role. Business Owners cannot have additional roles.');
        }

        if (in_array('portal_owner', $requestedRoles) && count($requestedRoles) > 1) {
            return $this->validationErrorResponse([], 'Portal Owner must be the only role. Portal Owners cannot have additional roles.');
        }

        try {
            DB::beginTransaction();

            // Get business_id from the selected branch or current user
            $branch = Branch::find($request->branch_id);
            $businessId = $branch ? $branch->business_id : $user->business_id;

            $newUser = User::create([
                'business_id' => $businessId,
                'branch_id' => $request->branch_id,
                'name' => $request->name,
                'email' => $request->email,
                'phone' => $request->phone,
                'password' => Hash::make($request->password),
                'is_active' => $request->get('is_active', true),
            ]);

            // Assign roles
            foreach ($requestedRoles as $role) {
                DB::table('user_roles')->insert([
                    'user_id' => $newUser->id,
                    'role' => $role,
                    'created_at' => now(),
                ]);
            }

            DB::commit();

            $newUser->load(['business', 'branch', 'roles']);

            return $this->createdResponse([
                'user' => [
                    'id' => $newUser->id,
                    'name' => $newUser->name,
                    'phone' => $newUser->phone,
                    'email' => $newUser->email,
                    'is_active' => $newUser->is_active,
                    'business' => [
                        'id' => $newUser->business->id,
                        'business_name' => $newUser->business->business_name,
                        'business_code' => $newUser->business->business_code,
                    ],
                    'branch' => [
                        'id' => $newUser->branch->id,
                        'name' => $newUser->branch->name,
                        'code' => $newUser->branch->code,
                    ],
                    'roles' => $newUser->roles->pluck('role')->toArray(),
                    'created_at' => $newUser->created_at,
                ],
            ], 'User created successfully');

        } catch (\Exception $e) {
            DB::rollBack();

            return $this->serverErrorResponse('Failed to create user: '.$e->getMessage());
        }
    }

    /**
     * Display the specified user
     */
    public function show(User $user): JsonResponse
    {
        $this->authorize('view', $user);

        $user->load(['branch', 'roles']);

        return $this->successResponse([
            'user' => [
                'id' => $user->id,
                'name' => $user->name,
                'phone' => $user->phone,
                'email' => $user->email,
                'is_active' => $user->is_active,
                'last_login_at' => $user->last_login_at,
                'branch' => [
                    'id' => $user->branch->id,
                    'name' => $user->branch->name,
                    'code' => $user->branch->code,
                ],
                'roles' => $user->roles->pluck('role')->toArray(),
                'created_at' => $user->created_at,
                'updated_at' => $user->updated_at,
            ],
        ], 'User retrieved successfully');
    }

    /**
     * Update the specified user
     */
    public function update(Request $request, User $user): JsonResponse
    {
        $this->authorize('update', $user);

        $validator = Validator::make($request->all(), [
            'name' => 'sometimes|string|max:255',
            'email' => 'sometimes|nullable|email|unique:users,email,'.$user->id,
            'phone' => 'sometimes|string|unique:users,phone,'.$user->id,
            'password' => 'sometimes|nullable|string|min:8',
            'branch_id' => 'sometimes|exists:branches,id',
            'roles' => 'sometimes|array',
            'roles.*' => 'in:portal_owner,business_owner,manager,accountant,delivery_staff,counter_staff',
            'is_active' => 'sometimes|boolean',
        ]);

        if ($validator->fails()) {
            return $this->validationErrorResponse($validator->errors()->toArray());
        }

        // Check branch permissions for branch changes
        if ($request->has('branch_id') && $request->branch_id !== $user->branch_id) {
            if (! $request->user()->can('createInBranch', [User::class, $request->branch_id])) {
                return $this->forbiddenResponse('You do not have permission to move users to this branch.');
            }
        }

        // Role assignment restrictions - ONLY Portal Owner and Business Owner can assign roles
        $currentUser = $request->user();
        $requestedRoles = $request->get('roles', []);

        // Check if user has permission to assign roles (only if roles are being updated)
        if ($request->has('roles') && ! $currentUser->can('assignRoles', User::class)) {
            return $this->forbiddenResponse('You do not have permission to assign roles. Only Portal Owners and Business Owners can assign roles to users.');
        }

        // Only Portal Owners can assign portal_owner roles
        if ($request->has('roles') && in_array('portal_owner', $requestedRoles) && ! $currentUser->hasRole('portal_owner')) {
            return $this->forbiddenResponse('Only Portal Owners can assign portal_owner roles.');
        }

        // Business Owner and Portal Owner must be exclusive roles (no other roles allowed)
        if ($request->has('roles')) {
            if (in_array('business_owner', $requestedRoles) && count($requestedRoles) > 1) {
                return $this->validationErrorResponse([], 'Business Owner must be the only role. Business Owners cannot have additional roles.');
            }

            if (in_array('portal_owner', $requestedRoles) && count($requestedRoles) > 1) {
                return $this->validationErrorResponse([], 'Portal Owner must be the only role. Portal Owners cannot have additional roles.');
            }
        }

        try {
            DB::beginTransaction();

            $updateData = $request->only(['name', 'email', 'phone', 'is_active']);

            if ($request->has('branch_id')) {
                $updateData['branch_id'] = $request->branch_id;
            }

            if ($request->has('password') && ! empty($request->password)) {
                $updateData['password'] = Hash::make($request->password);
            }

            $user->update($updateData);

            // Update roles if provided
            if ($request->has('roles')) {
                // Remove existing roles
                DB::table('user_roles')->where('user_id', $user->id)->delete();

                // Add new roles
                foreach ($requestedRoles as $role) {
                    DB::table('user_roles')->insert([
                        'user_id' => $user->id,
                        'role' => $role,
                        'created_at' => now(),
                    ]);
                }
            }

            DB::commit();

            $user->load(['branch', 'roles']);

            return $this->successResponse([
                'user' => [
                    'id' => $user->id,
                    'name' => $user->name,
                    'phone' => $user->phone,
                    'email' => $user->email,
                    'is_active' => $user->is_active,
                    'branch' => [
                        'id' => $user->branch->id,
                        'name' => $user->branch->name,
                        'code' => $user->branch->code,
                    ],
                    'roles' => $user->roles->pluck('role')->toArray(),
                    'updated_at' => $user->updated_at,
                ],
            ], 'User updated successfully');

        } catch (\Exception $e) {
            DB::rollBack();

            return $this->serverErrorResponse('Failed to update user: '.$e->getMessage());
        }
    }

    /**
     * Remove the specified user
     */
    public function destroy(User $user): JsonResponse
    {
        $this->authorize('delete', $user);

        try {
            $user->delete();

            return $this->successResponse(null, 'User deleted successfully');

        } catch (\Exception $e) {
            return $this->serverErrorResponse('Failed to delete user: '.$e->getMessage());
        }
    }

    /**
     * Get user statistics (Only for Portal Owners and Business Owners)
     * Updated: 2025-10-18 - Fixed business_id derivation for business owners
     */
    public function statistics(Request $request): JsonResponse
    {
        $this->authorize('viewAny', User::class);

        $currentUser = $request->user();

        // Access Control: Only Portal Owners and Business Owners can view statistics
        if (! $currentUser->hasAnyRole(['portal_owner', 'business_owner'])) {
            return $this->forbiddenResponse('Unauthorized. Only Portal Owners and Business Owners can view user statistics.');
        }

        $query = User::query();

        // Get business_id for business owners (from user or branch)
        $businessId = $currentUser->business_id;
        if (! $businessId && $currentUser->branch_id) {
            $branch = \App\Models\Branch::find($currentUser->branch_id);
            $businessId = $branch ? $branch->business_id : null;
        }

        // Apply context filtering based on user role
        if ($currentUser->hasRole('portal_owner')) {
            // Portal Owners: Apply context filtering based on portal owner context
            $portalBusinessId = $request->attributes->get('portal_business_context');
            $portalBranchId = $request->attributes->get('portal_branch_context');

            if ($portalBranchId) {
                // Branch Mode: Show only users from the selected branch
                $query->where('branch_id', $portalBranchId);
            } elseif ($portalBusinessId) {
                // Business Mode: Show users from the selected business
                $query->where('business_id', $portalBusinessId);
            }
            // Portal Mode: No additional filtering (show all users)
        } elseif ($currentUser->hasRole('business_owner')) {
            // Business Owners: Show users from their business (use derived business_id if needed)
            $query->where('business_id', $businessId);
        } elseif ($currentUser->hasRole('manager')) {
            // Managers: Show users from their branch
            $query->where('branch_id', $currentUser->branch_id);
        } else {
            // Other roles: Show users from their branch
            $query->where('branch_id', $currentUser->branch_id);
        }

        // Role-based security filtering (prevent privilege escalation)
        // Portal owners and business owners can see all users (no filtering)
        if ($currentUser->hasRole('portal_owner') || $currentUser->hasRole('business_owner')) {
            // No additional filtering for portal owners and business owners
        } elseif ($currentUser->hasRole('manager')) {
            // Managers can only see users with equal or lower privileges
            $query->whereDoesntHave('roles', function ($q) {
                $q->whereIn('role', ['portal_owner', 'business_owner', 'manager']);
            });
        } elseif ($currentUser->hasRole('accountant')) {
            // Accountants can only see users with lower privileges
            $query->whereDoesntHave('roles', function ($q) {
                $q->whereIn('role', ['portal_owner', 'business_owner', 'manager', 'accountant']);
            });
        } elseif ($currentUser->hasRole('delivery_staff')) {
            // Delivery staff can only see users with lower privileges
            $query->whereDoesntHave('roles', function ($q) {
                $q->whereIn('role', ['portal_owner', 'business_owner', 'manager', 'accountant', 'delivery_staff']);
            });
        } elseif ($currentUser->hasRole('counter_staff')) {
            // Counter staff can only see users with lower privileges
            $query->whereDoesntHave('roles', function ($q) {
                $q->whereIn('role', ['portal_owner', 'business_owner', 'manager', 'accountant', 'delivery_staff', 'counter_staff']);
            });
        }

        // Exclude current user from statistics (security measure)
        $query->where('id', '!=', $request->user()->id);

        // Clone query for each count to avoid query modification issues
        $totalUsers = (clone $query)->count();
        $activeUsers = (clone $query)->where('is_active', true)->count();
        $inactiveUsers = (clone $query)->where('is_active', false)->count();

        // Role statistics with proper context filtering
        $roleStatsQuery = DB::table('user_roles')
            ->join('users', 'user_roles.user_id', '=', 'users.id')
            ->where('users.id', '!=', $request->user()->id); // Exclude current user

        // Apply same context filtering as main query
        if ($currentUser->hasRole('portal_owner')) {
            $portalBusinessId = $request->attributes->get('portal_business_context');
            $portalBranchId = $request->attributes->get('portal_branch_context');

            if ($portalBranchId) {
                $roleStatsQuery->where('users.branch_id', $portalBranchId);
            } elseif ($portalBusinessId) {
                $roleStatsQuery->where('users.business_id', $portalBusinessId);
            }
        } elseif ($currentUser->hasRole('business_owner')) {
            $roleStatsQuery->where('users.business_id', $businessId);
        } elseif ($currentUser->hasRole('manager')) {
            $roleStatsQuery->where('users.branch_id', $currentUser->branch_id);
        } else {
            $roleStatsQuery->where('users.branch_id', $currentUser->branch_id);
        }

        // Role-based security filtering for statistics
        if ($currentUser->hasRole('manager')) {
            $roleStatsQuery->whereNotIn('user_roles.role', ['portal_owner', 'business_owner', 'manager']);
        } elseif ($currentUser->hasRole('accountant')) {
            $roleStatsQuery->whereNotIn('user_roles.role', ['portal_owner', 'business_owner', 'manager', 'accountant']);
        } elseif ($currentUser->hasRole('delivery_staff')) {
            $roleStatsQuery->whereNotIn('user_roles.role', ['portal_owner', 'business_owner', 'manager', 'accountant', 'delivery_staff']);
        } elseif ($currentUser->hasRole('counter_staff')) {
            $roleStatsQuery->whereNotIn('user_roles.role', ['portal_owner', 'business_owner', 'manager', 'accountant', 'delivery_staff', 'counter_staff']);
        }

        $roleStats = $roleStatsQuery
            ->select('user_roles.role', DB::raw('count(*) as count'))
            ->groupBy('user_roles.role')
            ->get()
            ->pluck('count', 'role');

        return $this->successResponse([
            'total_users' => $totalUsers,
            'active_users' => $activeUsers,
            'inactive_users' => $inactiveUsers,
            'role_distribution' => $roleStats,
        ], 'User statistics retrieved successfully');
    }

    /**
     * Get available branches for user creation
     */
    public function availableBranches(Request $request): JsonResponse
    {
        $this->authorize('create', User::class);

        $user = $request->user();
        $branches = Branch::where('is_active', true);

        // Isolation: branch options must never leak other businesses' branches.
        // Portal owners see branches of the selected business (all in Portal Mode);
        // business owners see ONLY their own business's branches; everyone else
        // (e.g. managers) is locked to their own branch.
        if ($user->hasRole('portal_owner')) {
            $businessId = $request->attributes->get('portal_business_context');
            if ($businessId) {
                $branches->where('business_id', $businessId);
            }
        } elseif ($user->hasRole('business_owner')) {
            $branches->where('business_id', $user->business_id);
        } else {
            $branches->where('id', $user->branch_id);
        }

        $branches = $branches->select('id', 'name', 'code')->get();

        return $this->successResponse($branches, 'Available branches retrieved successfully');
    }

    /**
     * Get delivery staff for assignment
     */
    public function deliveryStaff(Request $request): JsonResponse
    {
        $this->authorize('viewAny', User::class);

        $query = User::with(['business', 'branch'])
            ->where('is_active', true)
            ->whereHas('roles', function ($q) {
                $q->where('role', 'delivery_staff');
            });

        $currentUser = $request->user();

        // Business-level scoping
        if ($currentUser->hasRole('portal_owner')) {
            // Portal Owners can see delivery staff from selected business/branch
            $businessId = $request->attributes->get('portal_business_context');
            $branchId = $request->attributes->get('portal_branch_context');

            if ($branchId) {
                $query->where('branch_id', $branchId);
            } elseif ($businessId) {
                $query->where('business_id', $businessId);
            }
        } elseif ($currentUser->hasRole('business_owner')) {
            // Business Owners can see delivery staff in their business
            $query->where('business_id', $currentUser->business_id);
        } else {
            // Other roles see only delivery staff in their branch
            $query->where('branch_id', $currentUser->branch_id);
        }

        // Apply branch filter if provided
        if ($request->has('branch_id') && $request->branch_id) {
            $query->where('branch_id', $request->branch_id);
        }

        $staff = $query->select('id', 'name', 'phone', 'email', 'is_active', 'business_id', 'branch_id')
            ->get()
            ->map(function ($user) {
                // Get delivery statistics for each staff member
                $deliveryStats = DB::table('deliveries')
                    ->where('assigned_to', $user->id)
                    ->selectRaw('
                        COUNT(*) as total_deliveries,
                        COUNT(CASE WHEN status = ? THEN 1 END) as pending_deliveries,
                        COUNT(CASE WHEN status = ? THEN 1 END) as assigned_deliveries,
                        COUNT(CASE WHEN status = ? THEN 1 END) as completed_deliveries
                    ', ['pending', 'assigned', 'delivered'])
                    ->first();

                return [
                    'id' => $user->id,
                    'name' => $user->name,
                    'phone' => $user->phone,
                    'email' => $user->email,
                    'is_active' => $user->is_active,
                    'total_deliveries' => $deliveryStats->total_deliveries ?? 0,
                    'pending_deliveries' => $deliveryStats->pending_deliveries ?? 0,
                    'assigned_deliveries' => $deliveryStats->assigned_deliveries ?? 0,
                    'completed_deliveries' => $deliveryStats->completed_deliveries ?? 0,
                ];
            });

        return $this->successResponse($staff, 'Delivery staff retrieved successfully');
    }

    /**
     * Check user permissions for role assignment
     */
    public function checkPermissions(Request $request): JsonResponse
    {
        $user = $request->user();

        return $this->successResponse([
            'can_assign_roles' => $user->can('assignRoles', User::class),
            'can_assign_portal_owner' => $user->hasRole('portal_owner'),
            'is_portal_owner' => $user->hasRole('portal_owner'),
            'is_business_owner' => $user->hasRole('business_owner'),
            'is_manager' => $user->hasRole('manager'),
        ], 'Permissions retrieved successfully');
    }

    /**
     * Get user's accessible resources for frontend navigation
     */
    public function accessibleResources(Request $request): JsonResponse
    {
        $user = $request->user();
        $accessibleResources = $user->getAccessibleResources();

        return $this->successResponse([
            'user' => [
                'id' => $user->id,
                'name' => $user->name,
                'roles' => $user->roles->pluck('role')->toArray(),
            ],
            'accessible_resources' => $accessibleResources,
            'permissions' => $user->getAllPermissions(),
        ], 'Accessible resources retrieved successfully');
    }
}
