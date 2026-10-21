<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Traits\ApiResponse;
use App\Models\Branch;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;

/**
 * BranchController - Branch/location management
 *
 * Manages organizational branches with context-aware filtering for multi-tenancy.
 * Portal owners see all branches, business owners see their business branches.
 *
 * Features: Branch CRUD, statistics, context filtering, soft deletes with validation.
 * Authorization: Uses BranchPolicy, highly restricted creation/deletion.
 * Multi-Tenancy: Context-aware (Portal/Business/Branch modes).
 *
 * @see App\Policies\BranchPolicy
 */
class BranchController extends Controller
{
    use ApiResponse;

    /**
     * Display a listing of branches with statistics
     *
     * Retrieves branches with context-aware filtering based on user role.
     * Includes comprehensive statistics for dashboard display.
     *
     * Authorization:
     * - Portal Owner: Context-aware (Portal Mode or Business Mode)
     * - Business Owner: All branches in their business
     * - Other Roles: Only their assigned branch
     *
     * Portal Owner Modes:
     *
     * MODE 1 (Portal): No business context selected
     * - Shows all branches across all businesses
     * - Bypasses PortalOwnerContextScope for accurate counts
     * - Global system view
     *
     * MODE 2 (Business): Business context selected
     * - Shows only branches for selected business
     * - Normal withCount (respects business filter)
     * - Business-level view
     *
     * Business Owner Modes:
     *
     * MODE 1 (Business): No branch context
     * - Shows all branches in their business
     *
     * MODE 2 (Branch): Branch context selected
     * - Shows only selected branch
     * - Allows business owners to focus on specific branch
     *
     * Statistics Loaded:
     * - users: Count of staff members
     * - customers: Count of customers
     * - productVariants: Count of products
     * - brands: Count of brands
     * - categories: Count of categories
     * - subscriptions: Count of subscriptions
     * - deliveries: Count of deliveries
     * - invoices: Count of invoices
     * - payments: Count of payments
     * - suppliers: Count of suppliers
     *
     * Relationships:
     * - business: Branch's parent business
     *
     * Sorting:
     * - Ordered by name alphabetically
     *
     * Use Cases:
     * - Branch selection interface
     * - Dashboard branch statistics
     * - Performance comparison across branches
     * - Context switching for portal/business owners
     *
     * @param  Request  $request  HTTP request with user context
     * @return \Illuminate\Http\JsonResponse Branches with statistics
     */
    public function index(Request $request)
    {
        $user = $request->user();

        // Business-level scoping for branches
        if ($user->hasRole('portal_owner')) {
            // Portal Owners can see branches based on business context
            $businessId = $request->attributes->get('portal_business_context');

            $query = Branch::with('business')
                ->withCount(['users', 'brands', 'categories', 'subscriptions', 'deliveries', 'invoices', 'payments', 'suppliers']);

            // If business context is provided, filter to only that business's branches
            if ($businessId) {
                $query->where('business_id', $businessId);
                // Use normal withCount for business mode
                $query->withCount(['customers', 'productVariants', 'brands', 'categories', 'subscriptions', 'deliveries', 'invoices', 'payments', 'suppliers']);
            } else {
                // For portal mode, manually count customers and products to bypass scope
                $query->withCount(['customers' => function ($query) {
                    // Bypass the PortalOwnerContextScope for customer counts in portal mode
                    $query->withoutGlobalScope(\App\Models\Scopes\PortalOwnerContextScope::class);
                }]);
                $query->withCount(['productVariants' => function ($query) {
                    // Bypass the PortalOwnerContextScope for product variant counts in portal mode
                    $query->withoutGlobalScope(\App\Models\Scopes\PortalOwnerContextScope::class);
                }]);
                $query->withCount(['subscriptions' => function ($query) {
                    // Bypass the PortalOwnerContextScope for subscription counts in portal mode
                    $query->withoutGlobalScope(\App\Models\Scopes\PortalOwnerContextScope::class);
                }]);
            }

            $branches = $query->orderBy('name')->get();
        } elseif ($user->hasRole('business_owner')) {
            // Business Owners can see branches in their business
            $query = Branch::where('business_id', $user->business_id)
                ->with('business')
                ->withCount(['users', 'customers', 'productVariants', 'brands', 'categories', 'subscriptions', 'deliveries', 'invoices', 'payments', 'suppliers']);

            // Check if a specific branch is selected (Branch Mode)
            $branchId = $request->attributes->get('portal_branch_context');
            if ($branchId) {
                // Branch Mode: Show only the selected branch
                $query->where('id', $branchId);
            }
            // If no branch context, show all branches in business (Business Mode)

            $branches = $query->orderBy('name')->get();
        } else {
            // Other roles see only their branch
            $branches = Branch::where('id', $user->branch_id)
                ->with('business')
                ->withCount(['users', 'customers', 'productVariants', 'brands', 'categories', 'subscriptions', 'deliveries', 'invoices', 'payments', 'suppliers'])
                ->get();
        }

        return $this->successResponse($branches, 'Branches retrieved successfully');
    }

    /**
     * Store a newly created branch
     *
     * Creates new branch location. HIGHLY RESTRICTED - only portal owners
     * and business owners can create branches.
     *
     * Authorization:
     * - Uses create policy (BranchPolicy::create)
     * - Portal Owner: Can create for any business (requires business context)
     * - Business Owner: Can create for their business only
     * - All Other Roles: DENIED
     *
     * Validation:
     * - name: Required, string, max 255 characters
     * - code: Required, string, max 50, globally unique
     * - address: Optional, string (physical location)
     * - phone: Optional, string, max 20 characters
     * - timezone: Optional, string, max 50 (for scheduling)
     * - is_active: Optional, boolean (defaults to true)
     *
     * Business Assignment:
     * - Portal Owner: Uses portal_business_context from middleware
     *   - Must have business selected (returns error if not)
     *   - Cannot create branch without business context
     * - Business Owner: Uses their business_id
     *
     * Branch Code:
     * - Must be globally unique across all branches
     * - Used for identification and reporting
     * - Cannot be changed after creation (unique constraint)
     *
     * Auto-Set Fields:
     * - business_id: From context or user's business
     * - is_active: Defaults to true if not provided
     *
     * Use Cases:
     * - Opening new physical location
     * - Expanding business to new area
     * - Creating satellite office
     * - Multi-location management
     *
     * Important Notes:
     * - Portal owners must select business first
     * - Branch code cannot be changed later
     * - Highly restricted operation
     *
     * @param  Request  $request  HTTP request with branch details
     * @return \Illuminate\Http\JsonResponse Created branch (201)
     *
     * @throws \Illuminate\Validation\ValidationException if validation fails
     *
     * @see BranchPolicy::create() for authorization
     */
    public function store(Request $request)
    {
        // Authorize using policy
        $this->authorize('create', Branch::class);

        $user = $request->user();

        // Resolve business_id first so the code-uniqueness rule can be scoped to it
        if ($user->hasRole('portal_owner')) {
            // Get business_id from portal context (set by HandlePortalOwnerContext middleware)
            $businessId = $request->attributes->get('portal_business_context');
            if (! $businessId) {
                return $this->validationErrorResponse([], 'Business context is required. Please select a business first.');
            }
        } else {
            $businessId = $user->business_id;
        }

        $validator = Validator::make($request->all(), [
            'name' => 'required|string|max:255',
            'code' => [
                'nullable', 'string', 'max:50',
                Rule::unique('branches', 'code')->where(fn ($q) => $q
                    ->where('business_id', $businessId)
                    ->whereNull('deleted_at')),
            ],
            'address' => 'nullable|string',
            'phone' => 'nullable|string|max:20',
            'timezone' => 'nullable|string|max:50',
            'is_active' => 'boolean',
        ]);

        if ($validator->fails()) {
            return $this->validationErrorResponse($validator->errors()->toArray());
        }

        $branchData = $request->only([
            'name', 'code', 'address', 'phone', 'timezone', 'is_active',
        ]);
        $branchData['business_id'] = $businessId;

        // Auto-generate a readable, collision-safe code when the user leaves it blank
        if (empty($branchData['code'])) {
            $business = \App\Models\Business::find($branchData['business_id']);
            $branchData['code'] = app(\App\Services\CodeGeneratorService::class)->branchCode($business, $branchData['name']);
        }

        $branch = Branch::create($branchData);

        return $this->createdResponse($branch, 'Branch created successfully');
    }

    /**
     * Display the specified branch with details
     *
     * Retrieves complete branch information including statistics and user list.
     *
     * Authorization:
     * - Uses view policy (BranchPolicy::view)
     * - Portal Owner: Can view any branch
     * - Business Owner: Can view branches in their business
     * - Other Roles: Can view only their assigned branch
     *
     * Statistics Loaded:
     * - users: Count of staff
     * - customers: Count of customers
     * - inventory: Count of inventory items
     *
     * Relationships:
     * - users: All branch staff with:
     *   - Basic info (id, name, email, phone, is_active)
     *   - Role assignments
     *   - Filtered to active users
     *
     * Use Cases:
     * - Branch detail page
     * - Branch management interface
     * - Staff assignment review
     * - Branch statistics dashboard
     *
     * @param  Branch  $branch  Branch model (route binding)
     * @param  Request  $request  HTTP request
     * @return \Illuminate\Http\JsonResponse Branch with details
     *
     * @throws \Illuminate\Auth\Access\AuthorizationException if unauthorized
     */
    public function show(Branch $branch, Request $request)
    {
        // Authorize using policy
        $this->authorize('view', $branch);

        $branch->loadCount(['users', 'customers', 'inventory']);
        $branch->load(['users' => function ($query) {
            $query->select('id', 'name', 'email', 'phone', 'is_active', 'branch_id')
                ->with('roles');
        }]);

        return $this->successResponse($branch, 'Branch retrieved successfully');
    }

    /**
     * Update the specified branch
     *
     * Updates branch information. RESTRICTED to owners only.
     *
     * Authorization:
     * - Uses update policy (BranchPolicy::update)
     * - Portal Owner: Can update any branch
     * - Business Owner: Can update branches in their business
     * - All Other Roles: DENIED
     *
     * Validation:
     * - name: Optional, string, max 255
     * - code: Optional, string, max 50, unique (excluding current branch)
     * - address: Optional, string
     * - phone: Optional, string, max 20
     * - timezone: Optional, string, max 50
     * - is_active: Optional, boolean
     *
     * Non-Updateable Fields:
     * - business_id: Cannot change branch's business
     * - created_at: Immutable
     *
     * Use Cases:
     * - Update branch contact info
     * - Change branch status (activate/deactivate)
     * - Update physical address
     * - Correct branch name
     *
     * @param  Request  $request  HTTP request with updates
     * @param  Branch  $branch  Branch model (route binding)
     * @return \Illuminate\Http\JsonResponse Updated branch
     *
     * @throws \Illuminate\Auth\Access\AuthorizationException if unauthorized
     */
    public function update(Request $request, Branch $branch)
    {
        // Authorize using policy
        $this->authorize('update', $branch);

        $validator = Validator::make($request->all(), [
            'name' => 'sometimes|string|max:255',
            'code' => [
                'sometimes', 'string', 'max:50',
                Rule::unique('branches', 'code')
                    ->ignore($branch->id)
                    ->where(fn ($q) => $q
                        ->where('business_id', $branch->business_id)
                        ->whereNull('deleted_at')),
            ],
            'address' => 'nullable|string',
            'phone' => 'nullable|string|max:20',
            'timezone' => 'nullable|string|max:50',
            'is_active' => 'boolean',
        ]);

        if ($validator->fails()) {
            return $this->validationErrorResponse($validator->errors()->toArray());
        }

        $branch->update($request->only([
            'name', 'code', 'address', 'phone', 'timezone', 'is_active',
        ]));

        return $this->successResponse($branch, 'Branch updated successfully');
    }

    /**
     * Remove the specified branch (with safety checks)
     *
     * Deletes branch after comprehensive validation. HIGHLY RESTRICTED operation.
     *
     * Authorization:
     * - Uses delete policy (BranchPolicy::delete)
     * - Portal Owner: Can delete any branch
     * - Business Owner: Can delete branches in their business
     * - All Other Roles: DENIED
     *
     * Pre-Deletion Validation:
     *
     * CHECK 1: Users
     * - Verifies no users assigned to branch
     * - Rationale: Cannot delete branch with active staff
     * - Resolution: Reassign users to other branches first
     * - Error: "Cannot delete branch with existing users"
     *
     * CHECK 2: Customers
     * - Verifies no customers assigned to branch
     * - Rationale: Cannot delete branch with customer data
     * - Resolution: Reassign customers to other branches
     * - Error: "Cannot delete branch with existing customers"
     *
     * Deletion Type:
     * - Hard delete (permanently removes record)
     * - All related data must be cleaned up first
     * - Cannot be undone
     *
     * Use Cases:
     * - Closing physical location
     * - Consolidating branches
     * - Removing test/demo branches
     * - Business restructuring
     *
     * Important Notes:
     * - PERMANENT deletion (no soft delete)
     * - Must clean up all relationships first
     * - Highly restricted operation
     * - Cannot delete if any users or customers exist
     *
     * @param  Branch  $branch  Branch model (route binding)
     * @param  Request  $request  HTTP request
     * @return \Illuminate\Http\JsonResponse Success confirmation
     *
     * @throws \Illuminate\Auth\Access\AuthorizationException if unauthorized
     */
    public function destroy(Branch $branch, Request $request)
    {
        // Authorize using policy
        $this->authorize('delete', $branch);

        // Check if branch has users
        if ($branch->users()->count() > 0) {
            return $this->validationErrorResponse([], 'Cannot delete branch with existing users. Please reassign users first.');
        }

        // Check if branch has customers
        if ($branch->customers()->count() > 0) {
            return $this->validationErrorResponse([], 'Cannot delete branch with existing customers. Please reassign customers first.');
        }

        $branch->delete();

        return $this->successResponse(null, 'Branch deleted successfully');
    }

    /**
     * Get branch statistics
     */
    public function statistics(Branch $branch, Request $request)
    {
        // Authorize using policy
        $this->authorize('viewStatistics', $branch);

        $stats = [
            'users_count' => $branch->users()->count(),
            'customers_count' => $branch->customers()->count(),
            'active_users_count' => $branch->users()->where('is_active', true)->count(),
            'active_customers_count' => $branch->customers()->where('is_active', true)->count(),
            'inventory_items_count' => $branch->inventory()->count(),
            'total_sales_today' => $branch->counterSales()
                ->whereDate('created_at', today())
                ->sum('total_amount'),
            'total_deliveries_today' => $branch->customers()
                ->join('deliveries', 'customers.id', '=', 'deliveries.customer_id')
                ->whereDate('deliveries.delivery_date', today())
                ->count(),
        ];

        return $this->successResponse($stats, 'Branch statistics retrieved successfully');
    }

    /**
     * Switch user's current branch (for owners only)
     */
    public function switchBranch(Request $request)
    {
        $user = $request->user();

        // Only business owners and portal owners can switch branches
        if (! $user->hasAnyRole(['business_owner', 'portal_owner'])) {
            return $this->forbiddenResponse('Only business owners and portal owners can switch branches');
        }

        $validator = Validator::make($request->all(), [
            'branch_id' => 'required|uuid|exists:branches,id',
        ]);

        if ($validator->fails()) {
            return $this->validationErrorResponse($validator->errors()->toArray());
        }

        $branch = Branch::findOrFail($request->branch_id);

        // Isolation: business owners may only switch into branches of their own
        // business; portal owners may switch anywhere.
        if (! $user->hasRole('portal_owner') && $branch->business_id !== $user->business_id) {
            return $this->forbiddenResponse('Branch does not belong to your business');
        }

        // Update user's branch
        $user->update(['branch_id' => $branch->id]);

        // Refresh user data
        $user->load(['branch', 'roles']);

        return $this->successResponse([
            'user' => [
                'id' => $user->id,
                'name' => $user->name,
                'phone' => $user->phone,
                'email' => $user->email,
                'roles' => $user->roles->pluck('role')->toArray(),
                'branch' => [
                    'id' => $user->branch->id,
                    'name' => $user->branch->name,
                    'code' => $user->branch->code,
                ],
                'last_login_at' => $user->last_login_at,
            ],
        ], 'Branch switched successfully');
    }

    /**
     * Get available branches for switching (owners only)
     */
    public function availableBranches(Request $request)
    {
        $user = $request->user();

        // Business owners and portal owners can see available branches
        if (! $user->hasAnyRole(['business_owner', 'portal_owner'])) {
            return $this->forbiddenResponse('Only business owners and portal owners can view all branches');
        }

        // Portal owners see branches based on business context
        if ($user->hasRole('portal_owner')) {
            $businessId = $request->attributes->get('portal_business_context');

            $query = Branch::where('is_active', true)
                ->select('id', 'name', 'code', 'address', 'phone', 'business_id');

            // If business context is provided, filter to only that business's branches
            if ($businessId) {
                $query->where('business_id', $businessId);
            }

            $branches = $query->orderBy('name')->get();
        } else {
            // Business owners see only their business branches
            $branches = Branch::where('is_active', true)
                ->where('business_id', $user->business_id)
                ->select('id', 'name', 'code', 'address', 'phone', 'business_id')
                ->orderBy('name')
                ->get();
        }

        return $this->successResponse($branches, 'Available branches retrieved successfully');
    }
}
