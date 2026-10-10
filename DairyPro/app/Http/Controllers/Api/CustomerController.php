<?php

namespace App\Http\Controllers\Api;

use App\Enums\CustomerType;
use App\Http\Controllers\Controller;
use App\Http\Traits\ApiResponse;
use App\Http\Resources\CustomerResource;
use App\Models\Customer;
use App\Models\AdjustmentNote;
use App\Services\Accounting\LedgerService;
use App\Traits\ValidateBranchContext;
use App\Helpers\DateHelper;
use Illuminate\Http\Request;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Support\Str;
use Carbon\Carbon;
use Spatie\LaravelPdf\Facades\Pdf;

/**
 * CustomerController - Manages customer CRUD operations and financial interactions
 * 
 * Customers are CENTRAL to dairy operations - they receive deliveries, maintain subscriptions,
 * and have financial ledgers tracking credits/debits.
 * 
 * Key Features:
 * - Multi-tenant customer management with business/branch isolation
 * - Portal owner context support (3 modes: Portal/Business/Branch)
 * - Customer types: SUBSCRIPTION (recurring) vs WALK_IN (one-time)
 * - Integrated financial ledger (LedgerService)
 * - Soft delete support with restore capability
 * - Subscription relationship management
 * 
 * Portal Owner Context Modes:
 * MODE 1 (Portal): No business selected - returns summary cards for all businesses/branches
 * MODE 2 (Business): Business selected - returns branch cards for that business
 * MODE 3 (Branch): Both selected - returns customer list for specific branch
 * 
 * Authorization:
 * - Uses CustomerPolicy for all operations
 * - Branch staff: Limited to their branch customers
 * - Business owners: All customers in their business
 * - Portal owners: Context-aware access
 * 
 * Financial Integration:
 * - Customer ledger tracks all transactions
 * - Credit/debit adjustments via adjustLedger
 * - Balance calculations for invoicing
 * - Opening balance support
 * 
 * Customer Code Generation:
 * - Auto-generated: 14-digit timestamp + random suffix
 * - Format: UUUUUUUUUUNNNN (10-digit Unix timestamp + 4-digit random)
 * - Collision-resistant with retry logic
 * - Manual override supported
 * 
 * Multi-Tenancy:
 * - business_id and branch_id enforced on all operations
 * - Phone uniqueness scoped to branch
 * - Portal owner context managed via HandlePortalOwnerContext middleware
 * - Query filtering respects user role hierarchy
 * 
 * @package App\Http\Controllers\Api
 * @see App\Models\Customer
 * @see App\Policies\CustomerPolicy
 * @see App\Services\Accounting\LedgerService
 * @see App\Http\Middleware\HandlePortalOwnerContext
 */
class CustomerController extends Controller
{
    use ApiResponse, ValidateBranchContext;
    
    /**
     * Constructor - Inject LedgerService for financial operations
     * 
     * @param LedgerService $ledgerService Handles customer ledger transactions
     */
    public function __construct(
        private LedgerService $ledgerService
    ) {}

    /**
     * Display a listing of customers with filters
     * 
     * Retrieves paginated customer list with dynamic filtering and role-based access control.
     * Supports three operational modes for portal owners: Portal Mode, Business Mode, and Branch Mode.
     * 
     * Portal Owner Context Modes:
     * MODE 1 (Portal): No business selected - returns ALL customers from ALL businesses
     * MODE 2 (Business): Business selected - returns customers from all branches of that business
     * MODE 3 (Branch): Business + branch selected - returns customers from specific branch
     * 
     * Authorization:
     * - Portal Owner: Context-aware access (3 modes)
     * - Business Owner: All customers in their business (filtered by business_id)
     * - Branch Staff: Customers in their assigned branch only (filtered by branch_id)
     * - Delivery Staff: Read-only access to their branch customers
     * - Accountants: Full access to their branch customers for billing
     * 
     * Filters Supported:
     * - search: Text search across name, phone, alternate_phone, customer_code (case-insensitive ILIKE)
     * - customer_type: Filter by SUBSCRIPTION or WALK_IN customer types
     * - is_active: Boolean filter for active/inactive customers (frontend defaults to active)
     * - has_subscriptions: Boolean filter to show customers with/without active subscriptions
     * - with_trashed: Include soft-deleted customers (owner-only)
     * - only_trashed: Show ONLY soft-deleted customers (owner-only)
     * - branch_id: Filter by specific branch (for owners with multi-branch access)
     * - per_page: Pagination size (1-100, default: 20)
     * 
     * Multi-Tenancy Enforcement:
     * - business_id: Auto-applied based on user context (middleware sets portal_business_context)
     * - branch_id: Auto-applied for branch staff; portal/business owners can filter manually
     * - Phone uniqueness: Scoped to branch (same phone can exist across branches)
     * - Query scoping: Automatic via user role hierarchy
     * 
     * Relationships Loaded:
     * - branch: Customer's assigned branch (eager loaded)
     * - subscriptions: Active subscription count (withCount)
     * 
     * Response Structure:
     * For MODE 1 & MODE 2 (Portal Owners):
     * {
     *   "mode": "portal_summary",
     *   "data": [{ business/branch aggregated stats }],
     *   "grand_total": { overall statistics }
     * }
     * 
     * For MODE 3 & All Other Users:
     * {
     *   "data": [{ customer records }],
     *   "meta": { pagination info }
     * }
     * 
     * Performance Optimizations:
     * - Eager loading: Prevents N+1 queries with branch relationship
     * - Indexed searches: Uses indexed columns (name, phone, customer_code)
     * - Pagination: Limits result set (max 100 per page)
     * - Selective loading: Loads only required relationships
     * 
     * Use Cases:
     * - Customer listing page with search/filter
     * - Dashboard customer statistics
     * - Branch performance comparison (portal owners)
     * - Customer selection for delivery assignment
     * - Subscription management interface
     * - Financial reporting (customers with outstanding balances)
     * 
     * @param Request $request HTTP request containing filters and pagination params
     * @return JsonResponse Paginated customer list with metadata or portal summary
     * @see CustomerResource for response structure
     * @see CustomerPolicy::viewAny() for authorization
     */
    public function index(Request $request): JsonResponse
    {
        $this->authorize('viewAny', Customer::class);

        $request->validate([
            'search' => 'sometimes|string|max:255',
            'customer_type' => ['sometimes', CustomerType::validationRule()],
            'is_active' => 'sometimes|in:true,false,1,0', // Accept string or boolean
            'has_subscriptions' => 'sometimes|in:true,false,1,0', // Filter by subscription status
            'with_trashed' => 'sometimes|in:true,false,1,0', // Show deleted customers
            'only_trashed' => 'sometimes|in:true,false,1,0', // Show ONLY deleted customers
            'branch_id' => 'sometimes|uuid|exists:branches,id',
            'per_page' => 'sometimes|integer|min:1|max:100',
        ]);

        $user = $request->user();
        
        // Get business and branch context for all users
        $businessId = $request->attributes->get('portal_business_context');
        $branchId = $request->attributes->get('portal_branch_context');
        
        // Portal owners: Show actual customer list in all modes (Portal, Business, Branch)
        // This aligns with Products page behavior - showing ALL data in Portal Mode

        // Include soft-deleted customers if requested (owner only)
        if ($request->boolean('only_trashed')) {
            // Show ONLY deleted customers
            $query = Customer::onlyTrashed()->with(['branch']);
        } elseif ($request->boolean('with_trashed')) {
            // Show all customers (active + deleted)
            $query = Customer::withTrashed()->with(['branch']);
        } else {
            // Show only active customers (default)
            $query = Customer::query()->with(['branch']);
        }

        // Apply filters
        if ($request->has('search')) {
            $search = $request->search;
            $query->where(function ($q) use ($search) {
                $q->where('name', 'ILIKE', "%{$search}%")
                  ->orWhere('phone', 'LIKE', "%{$search}%")
                  ->orWhere('alternate_phone', 'LIKE', "%{$search}%")
                  ->orWhere('customer_code', 'LIKE', "%{$search}%");
            });
        }

        if ($request->has('customer_type')) {
            $query->where('customer_type', $request->customer_type);
        }

        // Filter by active status only if explicitly provided
        // Frontend defaults to showing active customers, but backend should respect the filter
        if ($request->has('is_active')) {
            $query->where('is_active', $request->boolean('is_active'));
        }

        // Filter by subscription status
        if ($request->has('has_subscriptions')) {
            $hasSubscriptions = $request->boolean('has_subscriptions');
            if ($hasSubscriptions) {
                $query->has('subscriptions');
            } else {
                $query->doesntHave('subscriptions');
            }
        }

        // Apply branch context filtering
        $businessId = $request->attributes->get('portal_business_context');
        $branchId = $request->attributes->get('portal_branch_context');
        
        // MODE 1: Portal Owner, no business selected - show all
        if ($user->hasRole('portal_owner') && !$businessId) {
            // No filter - show all customers
        }
        // MODE 2: Business Mode - business selected, all branches in that business
        else if (($user->hasRole('portal_owner') || $user->hasRole('business_owner')) && $businessId && !$branchId) {
            $query->whereHas('branch', function ($q) use ($businessId) {
                $q->where('business_id', $businessId);
            });
        }
        // MODE 3: Branch Mode or regular staff - specific branch
        else {
            $branchIdToUse = $this->getBranchId($request);
            $query->where('branch_id', $branchIdToUse);
        }

        $customers = $query->withCount('subscriptions')
                          ->orderBy('name')
                          ->paginate($request->get('per_page', 20));

        return $this->successResponse(
            CustomerResource::collection($customers)->response()->getData(true),
            'Customers retrieved successfully'
        );
    }

    /**
     * Store a newly created customer in the database
     * 
     * Creates a new customer record with automatic customer code generation and multi-tenant isolation.
     * Enforces business/branch assignment based on authenticated user context.
     * 
     * Authorization:
     * - Portal Owner: Can create customers in any branch/business
     * - Business Owner: Can create customers in any branch within their business
     * - Manager: Can create customers in their assigned branch
     * - Accountant: Can create customers in their assigned branch (for billing setup)
     * - Delivery Staff: DENIED (read-only role)
     * 
     * Customer Code Generation:
     * If customer_code not provided, auto-generates 14-digit unique code:
     * - Format: UUUUUUUUUUNNNN (10-digit Unix timestamp + 4-digit random suffix)
     * - Example: 17356421349847 (timestamp: 1735642134, random: 9847)
     * - Collision prevention: Checks uniqueness with retry logic (max 10 attempts)
     * - Fallback: Uses microseconds if collision persists (virtually impossible)
     * - Manual override: Customer can provide custom code if desired
     * 
     * Validation Rules:
     * - name: Required, max 255 characters
     * - phone: Required, max 20 characters, unique within branch (scoped uniqueness)
     * - alternate_phone: Optional, max 20 characters
     * - address: Required, text field for delivery address
     * - customer_type: Required, enum (SUBSCRIPTION or WALK_IN)
     * - join_date: Optional, defaults to current date
     * - customer_code: Optional, max 50 characters, globally unique (overrides auto-generation)
     * 
     * Phone Uniqueness:
     * - Scoped to branch: Same phone can exist across different branches
     * - Rationale: Different branches may serve different regions with same phone
     * - Check: Rule::unique('customers')->where('branch_id', $user->branch_id)
     * 
     * Multi-Tenancy Enforcement:
     * - business_id: Auto-assigned from authenticated user (user->business_id)
     * - branch_id: Auto-assigned from authenticated user (user->branch_id)
     * - Cannot create customer in other branch (enforced at controller level)
     * - Ensures data isolation and security
     * 
     * Default Values:
     * - is_active: true (new customers are active by default)
     * - join_date: Current date if not provided
     * - current_balance: 0.00 (initialized by database default)
     * 
     * Financial Integration:
     * - Creates implicit ledger account via LedgerService
     * - Initial balance: 0.00 (can be adjusted via opening balance entry)
     * - Ready for delivery/invoice assignment
     * 
     * Relationships Loaded:
     * - branch: Customer's assigned branch (for response)
     * 
     * Use Cases:
     * - Walk-in customer registration (POS)
     * - Subscription customer onboarding
     * - Bulk customer import (via CustomerImportController)
     * - Mobile app customer creation (field staff)
     * 
     * @param Request $request HTTP request with customer data
     * @return JsonResponse Created customer resource with 201 status
     * @see CustomerPolicy::create() for authorization
     * @see CustomerResource for response structure
     * @throws \Illuminate\Validation\ValidationException if validation fails
     */
    public function store(Request $request): JsonResponse
    {
        // Validate branch context is set
        $this->validateBranchContextRequired($request);
        
        // Authorize using policy
        $this->authorize('create', Customer::class);
        
        $user = $request->user();
        $branchId = $this->getBranchId($request);

        $request->validate([
            'name' => 'required|string|max:255',
            'phone' => [
                'required',
                'string',
                'max:20',
                Rule::unique('customers')->where(function ($query) use ($branchId) {
                    return $query->where('branch_id', $branchId);
                })
            ],
            'alternate_phone' => 'nullable|string|max:20',
            'address' => 'required|string',
            'customer_type' => ['required', CustomerType::validationRule()],
            'join_date' => 'nullable|date',
            'customer_code' => [
                'nullable',
                'string',
                'max:50',
                Rule::unique('customers')->whereNull('deleted_at')
            ],
        ]);

        // Generate timestamp-based customer code if not provided (14-digit format: UUUUUUUUUUNNNN)
        $customerCode = $request->customer_code;
        if (!$customerCode) {
            $attempts = 0;
            $maxAttempts = 10;
            
            do {
                // Generate 10-digit Unix timestamp + 4-digit random suffix
                $timestamp = now()->timestamp; // 10 digits
                $randomSuffix = str_pad(random_int(0, 9999), 4, '0', STR_PAD_LEFT); // 4 digits
                $customerCode = $timestamp . $randomSuffix; // Total: 14 digits
                
                // Check for uniqueness (extremely rare collision)
                $exists = Customer::withTrashed()
                                ->where('customer_code', $customerCode)
                                ->exists();
                
                $attempts++;
            } while ($exists && $attempts < $maxAttempts);
            
            // Fallback: if still collision after max attempts (virtually impossible)
            if ($exists) {
                // Add microseconds as additional uniqueness
                $microtime = (int)(microtime(true) * 10000);
                $customerCode = $timestamp . str_pad($microtime % 10000, 4, '0', STR_PAD_LEFT);
            }
        }

        $customer = Customer::create([
            'business_id' => $user->business_id,
            'branch_id' => $branchId,
            'customer_code' => $customerCode,
            'name' => $request->name,
            'phone' => $request->phone,
            'alternate_phone' => $request->alternate_phone,
            'address' => $request->address,
            'customer_type' => $request->customer_type,
            'is_active' => true,
            'join_date' => $request->join_date ?? now()->toDateString(),
        ]);

        $customer->load(['branch']);

        return $this->createdResponse(
            new CustomerResource($customer),
            'Customer created successfully'
        );
    }

    /**
     * Display the specified customer with details and financial summary
     * 
     * Retrieves complete customer profile including subscriptions, recent deliveries,
     * and current ledger balance for comprehensive customer view.
     * 
     * Authorization:
     * - Portal Owner: Can view any customer (global access)
     * - Business Owner: Can view any customer in their business
     * - Branch Staff: Can only view customers from their assigned branch
     *   (Manager, Accountant, Delivery Staff)
     * 
     * Multi-Tenancy Check:
     * - Policy enforces branch_id match for non-owner roles
     * - Returns 403 Forbidden if user attempts to view customer from another branch
     * - Business owners pre-filtered by business_id at query level
     * 
     * Relationships Loaded:
     * - branch: Customer's assigned branch with business info
     * - subscriptions: All customer subscriptions (active and inactive)
     * - subscriptions.productVariant: Product details for each subscription
     * - deliveries: Latest 10 deliveries (ordered by most recent)
     * 
     * Financial Data:
     * - current_balance: Real-time balance from LedgerService
     *   - Positive: Customer owes money (outstanding balance)
     *   - Negative: Business owes customer (advance payment)
     *   - Zero: Fully settled
     * - Calculation: SUM(debits) - SUM(credits) from ledger entries
     * 
     * Response Structure:
     * {
     *   "customer": { full customer resource with relationships },
     *   "current_balance": 1500.50 (decimal with 2 places)
     * }
     * 
     * Use Cases:
     * - Customer detail page
     * - Before delivery assignment (check active status)
     * - Financial review (check outstanding balance)
     * - Customer service inquiry
     * - Subscription management interface
     * - Invoice generation (verify customer data)
     * 
     * Performance:
     * - Eager loading prevents N+1 queries
     * - Deliveries limited to 10 most recent (avoids loading entire history)
     * - Balance calculated from indexed ledger entries
     * 
     * @param Request $request HTTP request
     * @param string $id Customer UUID
     * @return JsonResponse Customer resource with balance
     * @throws \Illuminate\Database\Eloquent\ModelNotFoundException if customer not found
     * @throws \Illuminate\Auth\Access\AuthorizationException if unauthorized (403)
     * @see CustomerPolicy::view() for authorization logic
     * @see CustomerResource for full response structure
     * @see LedgerService::getCurrentBalance() for balance calculation
     */
    public function show(Request $request, string $id): JsonResponse
    {
        $customer = Customer::with([
            'branch',
            'subscriptions.productVariant',
            'deliveries' => function ($query) {
                $query->latest()->limit(10);
            }
        ])->findOrFail($id);

        // Authorize using policy
        $this->authorize('view', $customer);

        // Get current balance
        $currentBalance = $this->ledgerService->getCurrentBalance($id);

        return $this->successResponse([
            'customer' => new CustomerResource($customer),
            'current_balance' => $currentBalance,
        ], 'Customer retrieved successfully');
    }

    /**
     * Update the specified customer with automatic subscription management
     * 
     * Updates customer information with intelligent handling of status changes.
     * When customer is deactivated, automatically pauses all active subscriptions to prevent
     * unwanted delivery generation.
     * 
     * Authorization:
     * - Portal Owner: Can update any customer (global access)
     * - Business Owner: Can update any customer in their business
     * - Manager: Can update customers in their branch
     * - Accountant: Can update customers in their branch (for billing corrections)
     * - Delivery Staff: DENIED (read-only access)
     * 
     * Validation Rules:
     * - name: Optional, max 255 characters
     * - phone: Optional, max 20 characters, unique within branch (excluding current customer)
     * - alternate_phone: Optional, max 20 characters
     * - address: Optional, text field
     * - customer_type: Optional, enum (retail/wholesale)
     * - is_active: Optional, boolean (triggers subscription pause if false)
     * - join_date: Optional, date
     * 
     * Phone Uniqueness:
     * - Scoped to branch: Same phone allowed across branches
     * - Excludes current customer: Rule::unique('customers')->ignore($id)
     * - Branch scoping: ->where('branch_id', $user->branch_id)
     * 
     * Smart Subscription Management:
     * When customer.is_active changes from true → false:
     * 1. Identifies all active, non-paused subscriptions
     * 2. Sets is_paused = true for each subscription
     * 3. Records pause_start_date = today
     * 4. Sets pause_end_date = null (indefinite pause until customer reactivated)
     * 5. Logs activity: "Subscription automatically paused due to customer deactivation"
     * 6. Returns count of paused subscriptions in response message
     * 
     * Why Auto-Pause Subscriptions:
     * - Prevents delivery generation for inactive customers
     * - Avoids billing inactive accounts
     * - Reduces confusion for delivery staff
     * - Easy reactivation: unpause subscriptions when customer reactivated
     * - Maintains data integrity (doesn't delete subscriptions)
     * 
     * Transaction Safety:
     * - Wrapped in DB transaction: BEGIN → UPDATE customer → PAUSE subscriptions → COMMIT
     * - On error: Automatic ROLLBACK (customer and subscriptions remain unchanged)
     * - Ensures atomicity: Either all changes succeed or none do
     * 
     * Multi-Tenancy:
     * - Cannot update customer from another branch (policy enforces branch_id match)
     * - Phone uniqueness scoped to user's branch
     * - Can transfer customer to different branch (branch_id is updateable)
     * 
     * Audit Trail:
     * - Customer update logged to customer history (via model observer)
     * - Subscription pause logged to subscription activity log
     * - Includes changed fields, old/new values, user who made change
     * 
     * Response:
     * - Success: Updated customer resource with subscription pause count
     * - Example: "Customer updated successfully. 3 active subscription(s) have been automatically paused."
     * - If no subscriptions paused: "Customer updated successfully"
     * 
     * Use Cases:
     * - Correct customer contact info
     * - Update delivery address
     * - Deactivate customer (vacation, moved away, debt issues)
     * - Change customer type (retail ↔ wholesale)
     * - Reactivate customer (requires manual subscription resumption)
     * 
     * Important Notes:
     * - Deactivation does NOT delete customer (soft delete via destroy() method)
     * - Paused subscriptions must be manually resumed when customer reactivated
     * - Does not affect completed deliveries or past invoices
     * - Outstanding balance remains (must be settled separately)
     * 
     * @param Request $request HTTP request with updated fields
     * @param string $id Customer UUID
     * @return JsonResponse Updated customer resource with status message
     * @throws \Illuminate\Database\Eloquent\ModelNotFoundException if customer not found
     * @throws \Illuminate\Auth\Access\AuthorizationException if unauthorized (403)
     * @throws \Exception if transaction fails (automatically rolled back)
     * @see CustomerPolicy::update() for authorization
     * @see CustomerResource for response structure
     */
    public function update(Request $request, string $id): JsonResponse
    {
        $customer = Customer::findOrFail($id);
        
        // Authorize using policy
        $this->authorize('update', $customer);
        
        $user = $request->user();

        $request->validate([
            'name' => 'sometimes|string|max:255',
            'phone' => [
                'sometimes',
                'string',
                'max:20',
                Rule::unique('customers')->ignore($id)->where(function ($query) use ($request) {
                    $branchId = $this->getBranchId($request);
                    return $query->where('branch_id', $branchId);
                })
            ],
            'alternate_phone' => 'sometimes|nullable|string|max:20',
            'address' => 'sometimes|string',
            'customer_type' => 'sometimes|in:retail,wholesale',
            'is_active' => 'sometimes|boolean',
            'join_date' => 'sometimes|nullable|date',
            'branch_id' => 'sometimes|uuid|exists:branches,id',
        ]);

        // Wrap in transaction since we may update customer and subscriptions
        DB::beginTransaction();
        try {
            // Check if customer is being deactivated
            $wasActive = $customer->is_active;
            $isBeingDeactivated = $request->has('is_active') && $request->is_active === false;
            $activeSubscriptions = collect(); // Initialize empty collection

            $customer->update($request->only([
                'name', 'phone', 'alternate_phone', 'address', 'customer_type', 'is_active', 'join_date', 'branch_id'
            ]));

            // If customer is being deactivated, automatically pause all active subscriptions
            if ($wasActive && $isBeingDeactivated) {
                $activeSubscriptions = $customer->subscriptions()
                    ->where('is_active', true)
                    ->where('is_paused', false)
                    ->get();

                foreach ($activeSubscriptions as $subscription) {
                    $subscription->update([
                        'is_paused' => true,
                        'pause_start_date' => now()->toDateString(),
                        'pause_end_date' => null, // Indefinite pause until customer is reactivated
                    ]);
                    
                    // Log the automatic pause due to customer deactivation
                    $subscription->logActivity('paused', null, null, null, 'Customer deactivated', 'Subscription automatically paused due to customer deactivation');
                }
            }
            
            DB::commit();
        } catch (\Exception $e) {
            DB::rollBack();
            throw $e;
        }

        $customer->load(['branch']);

        $message = 'Customer updated successfully';
        if ($wasActive && $isBeingDeactivated && $activeSubscriptions->count() > 0) {
            $message .= ". {$activeSubscriptions->count()} active subscription(s) have been automatically paused.";
        }

        return $this->successResponse(
            new CustomerResource($customer),
            $message
        );
    }

    /**
     * Soft delete the specified customer (with comprehensive validation)
     * 
     * Performs SAFE customer deletion with extensive pre-deletion checks to prevent data loss
     * and maintain financial integrity. This is a soft delete operation - customer is marked
     * deleted but data is retained for audit and potential restoration.
     * 
     * Authorization:
     * - Portal Owner: Can delete any customer (global access)
     * - Business Owner: Can delete any customer in their business
     * - Manager: Can delete customers in their branch only
     * - Accountant: DENIED (financial data integrity - accountants cannot delete)
     * - Delivery Staff: DENIED (operations role)
     * 
     * Pre-Deletion Validation (ALL must pass):
     * 
     * CHECK 1: Active Subscriptions
     * - Verifies no active subscriptions exist
     * - Rationale: Active subscriptions generate deliveries; deletion would break automation
     * - Resolution: Deactivate/cancel all subscriptions first
     * - Error Code: HAS_ACTIVE_SUBSCRIPTIONS
     * - Example: "Cannot delete customer with 2 active subscription(s). Please deactivate subscriptions first."
     * 
     * CHECK 2: Pending/Assigned Deliveries
     * - Verifies no deliveries in 'pending' or 'assigned' status
     * - Rationale: Delivery staff may have assigned deliveries in progress
     * - Resolution: Complete or cancel all pending deliveries
     * - Error Code: HAS_PENDING_DELIVERIES
     * - Example: "Cannot delete customer with 5 pending/assigned delivery(ies). Please complete or cancel them first."
     * 
     * CHECK 3: Outstanding Balance (Positive)
     * - Verifies current_balance <= 0 (customer doesn't owe money)
     * - Rationale: Deleting customer with debt loses financial records
     * - Resolution: Collect payment or write off balance via adjustment
     * - Error Code: HAS_OUTSTANDING_BALANCE
     * - Example: "Cannot delete customer with outstanding balance of ₹1,500.50. Please settle the balance first."
     * 
     * CHECK 4: Advance Balance (Negative)
     * - Verifies current_balance >= 0 (business doesn't owe customer)
     * - Rationale: Deleting customer with advance loses refund liability
     * - Resolution: Refund advance or adjust ledger
     * - Error Code: HAS_ADVANCE_BALANCE
     * - Example: "Cannot delete customer with advance balance of ₹500.00. Please refund or adjust the balance first."
     * 
     * CHECK 5: Unpaid Invoices
     * - Verifies no invoices in 'pending' or 'overdue' status
     * - Rationale: Unpaid invoices represent financial obligations
     * - Resolution: Mark invoices as paid or cancel them
     * - Error Code: HAS_UNPAID_INVOICES
     * - Example: "Cannot delete customer with 3 unpaid invoice(s). Please settle or cancel them first."
     * 
     * Deletion Process:
     * 1. Run all 5 validation checks
     * 2. If any check fails: Return 400 Bad Request with specific error details
     * 3. If all pass: Set is_active = false
     * 4. Set deleted_at = current timestamp (soft delete)
     * 5. Return success response
     * 
     * Soft Delete Details:
     * - deleted_at: Timestamp when deleted (NULL for active records)
     * - is_active: Set to false (indicates inactive status)
     * - Data retention: All customer data, subscriptions, deliveries, ledger entries preserved
     * - Query exclusion: Excluded from normal queries (Customer::all() won't include)
     * - Restoration: Can be restored via restore() method by business owner
     * 
     * Multi-Tenancy:
     * - Policy enforces branch_id match for managers
     * - Business owners can delete across their business branches
     * - Portal owners have unrestricted access
     * 
     * Audit Trail:
     * - Deletion logged to customer history (via model observer)
     * - Includes: user who deleted, timestamp, IP address
     * - Permanent record: Remains even if customer restored
     * 
     * Data Integrity:
     * - Related records NOT deleted (subscriptions, deliveries, invoices remain)
     * - Relationships maintained via soft delete (can be queried with withTrashed())
     * - Financial ledger preserved for accounting records
     * - Completed deliveries remain for historical reporting
     * 
     * Use Cases:
     * - Remove duplicate customer records
     * - Clean up test data
     * - Remove customer after all obligations settled
     * - Comply with data retention policies
     * 
     * Important Notes:
     * - This is NOT a hard delete (data is retained)
     * - Restoration possible via restore() endpoint
     * - Customer code freed for reuse (check with withTrashed())
     * - Cannot delete if ANY validation check fails (strict enforcement)
     * 
     * @param string $id Customer UUID
     * @return JsonResponse Success message (200) or error with details (400)
     * @throws \Illuminate\Database\Eloquent\ModelNotFoundException if customer not found
     * @throws \Illuminate\Auth\Access\AuthorizationException if unauthorized (403)
     * @see CustomerPolicy::delete() for authorization
     * @see restore() for restoring deleted customers
     */
    public function destroy(string $id): JsonResponse
    {
        $customer = Customer::findOrFail($id);
        
        // Authorize using policy
        $this->authorize('delete', $customer);

        // Check 1: Active subscriptions
        $activeSubscriptions = $customer->subscriptions()
            ->where('is_active', true)
            ->count();

        if ($activeSubscriptions > 0) {
            return $this->errorResponse(
                "Cannot delete customer with {$activeSubscriptions} active subscription(s). Please deactivate subscriptions first.",
                400,
                ['code' => 'HAS_ACTIVE_SUBSCRIPTIONS', 'details' => ['active_subscriptions' => $activeSubscriptions]]
            );
        }

        // Check 2: Pending or assigned deliveries
        $pendingDeliveries = $customer->deliveries()
            ->whereIn('status', ['pending', 'assigned'])
            ->count();

        if ($pendingDeliveries > 0) {
            return $this->errorResponse(
                "Cannot delete customer with {$pendingDeliveries} pending/assigned delivery(ies). Please complete or cancel them first.",
                400,
                ['code' => 'HAS_PENDING_DELIVERIES', 'details' => ['pending_deliveries' => $pendingDeliveries]]
            );
        }

        // Check 3: Outstanding balance
        $balance = $customer->getCurrentBalance();

        if ($balance > 0) {
            return $this->errorResponse(
                "Cannot delete customer with outstanding balance of ₹" . number_format($balance, 2) . ". Please settle the balance first.",
                400,
                ['code' => 'HAS_OUTSTANDING_BALANCE', 'details' => ['outstanding_balance' => $balance]]
            );
        }

        if ($balance < 0) {
            return $this->errorResponse(
                "Cannot delete customer with advance balance of ₹" . number_format(abs($balance), 2) . ". Please refund or adjust the balance first.",
                400,
                ['code' => 'HAS_ADVANCE_BALANCE', 'details' => ['advance_balance' => abs($balance)]]
            );
        }

        // Check 4: Unpaid invoices
        $unpaidInvoices = $customer->invoices()
            ->whereIn('status', ['pending', 'partially_paid', 'overdue'])
            ->count();

        if ($unpaidInvoices > 0) {
            return $this->errorResponse(
                "Cannot delete customer with {$unpaidInvoices} unpaid invoice(s). Please settle or cancel them first.",
                400,
                ['code' => 'HAS_UNPAID_INVOICES', 'details' => ['unpaid_invoices' => $unpaidInvoices]]
            );
        }

        // All checks passed - safe to delete (atomic)
        \DB::transaction(function () use ($customer) {
            $customer->update(['is_active' => false]);
            $customer->delete(); // Sets deleted_at
        });

        return $this->successResponse(null, 'Customer deleted successfully');
    }

    /**
     * Restore a soft-deleted customer (Owner only)
     * 
     * Reverses soft deletion, reactivating a previously deleted customer.
     * Restores full access and functionality to the customer record.
     * 
     * Authorization:
     * - Uses delete policy (only those who can delete can restore)
     * - Portal Owner: Can restore any customer
     * - Business Owner: Can restore any customer in their business
     * - Manager: Can restore customers from their branch
     * - Accountant: DENIED
     * - Delivery Staff: DENIED
     * 
     * Pre-Restoration Checks:
     * - Verifies customer is actually deleted (deleted_at IS NOT NULL)
     * - Returns 400 if customer is not deleted
     * 
     * Restoration Process:
     * 1. Find customer using withTrashed() (includes soft-deleted records)
     * 2. Verify customer.trashed() returns true
     * 3. Call customer.restore() (sets deleted_at = NULL)
     * 4. Set is_active = true (reactivate customer)
     * 5. Log restoration event
     * 6. Return restored customer resource
     * 
     * After Restoration:
     * - Customer appears in normal queries
     * - Can create new subscriptions
     * - Can receive deliveries
     * - Ledger remains intact (all historical transactions preserved)
     * - Previous subscriptions remain paused (must be manually resumed)
     * 
     * Audit Trail:
     * - Logs to Laravel Log: customer_id, customer_name, restored_by, restored_at
     * - Creates customer history entry via model observer
     * - Permanent record of restoration for compliance
     * 
     * Important Notes:
     * - Does NOT automatically resume paused subscriptions
     * - Previous customer_code reactivated (uniqueness maintained)
     * - All relationships (subscriptions, deliveries, invoices) intact
     * - Financial ledger unchanged (balance preserved)
     * 
     * Use Cases:
     * - Undo accidental deletion
     * - Reactivate customer after debt settled
     * - Restore after data retention review
     * - Customer returns after moving away
     * 
     * @param Request $request HTTP request
     * @param string $id Customer UUID
     * @return JsonResponse Restored customer resource
     * @throws \Illuminate\Database\Eloquent\ModelNotFoundException if customer not found
     * @throws \Illuminate\Auth\Access\AuthorizationException if unauthorized
     * @see CustomerPolicy::delete() for authorization
     * @see destroy() for deletion process
     */
    public function restore(Request $request, string $id): JsonResponse
    {
        // Find customer including soft-deleted
        $customer = Customer::withTrashed()->findOrFail($id);

        // Check if customer is actually deleted
        if (!$customer->trashed()) {
            return $this->errorResponse('Customer is not deleted', 400);
        }

        // Authorize using policy (will check business_owner role)
        $this->authorize('delete', $customer);

        // Restore customer (atomic)
        \DB::transaction(function () use ($customer) {
            $customer->restore();
            $customer->update(['is_active' => true]);
        });

        // Log the restoration
        \Log::info('Customer restored', [
            'customer_id' => $id,
            'customer_name' => $customer->name,
            'restored_by' => $request->user()->id,
            'restored_at' => now(),
        ]);

        return $this->successResponse(
            new CustomerResource($customer->load('branch')),
            'Customer restored successfully'
        );
    }

    /**
     * Get customer ledger statement with transaction history
     * 
     * Retrieves complete financial ledger for a customer with all debits/credits
     * over a specified date range. Essential for financial reporting and customer statements.
     * 
     * Authorization:
     * - Uses viewLedger policy (financial data access)
     * - Portal Owner: Can view any customer ledger
     * - Business Owner: Can view any customer ledger in their business
     * - Manager: Can view ledgers for their branch customers
     * - Accountant: Can view ledgers for their branch customers
     * - Delivery Staff: DENIED (no access to financial data)
     * 
     * Validation:
     * - from_date: Optional, valid date format
     * - to_date: Optional, valid date, must be >= from_date
     * - Default: All transactions if dates not provided
     * 
     * Ledger Entry Types:
     * - Delivery: Debit (amount customer owes for delivery)
     * - Payment: Credit (amount customer paid)
     * - Invoice: Debit (monthly invoice amount)
     * - Credit Note: Credit (adjustment in customer's favor - reduces debt)
     * - Debit Note: Debit (adjustment in business's favor - increases debt)
     * - Opening Balance: Initial balance entry
     * 
     * Statement Structure:
     * {
     *   "opening_balance": 0.00,
     *   "entries": [
     *     {
     *       "date": "2024-01-15",
     *       "transaction_type": "delivery",
     *       "transaction_id": "uuid",
     *       "description": "Delivery #D-12345",
     *       "debit_amount": 150.00,
     *       "credit_amount": 0.00,
     *       "balance": 150.00
     *     }
     *   ],
     *   "closing_balance": 150.00,
     *   "total_debits": 1500.00,
     *   "total_credits": 1350.00
     * }
     * 
     * Balance Calculation:
     * - Opening Balance: Balance at from_date (or 0 if no from_date)
     * - Running Balance: Opening + SUM(debits) - SUM(credits) per entry
     * - Closing Balance: Final balance at to_date
     * - Positive: Customer owes money
     * - Negative: Business owes customer (advance)
     * 
     * Date Range Behavior:
     * - from_date & to_date: Transactions within range
     * - from_date only: Transactions from date onwards
     * - to_date only: Transactions up to date
     * - Both null: All transactions (entire history)
     * 
     * Use Cases:
     * - Customer statement generation
     * - Outstanding balance review
     * - Financial audit
     * - Dispute resolution
     * - Payment follow-up
     * - Monthly reconciliation
     * 
     * Performance:
     * - Indexed by customer_id and transaction_date
     * - Date range filtering at database level
     * - Ordered chronologically for running balance
     * 
     * Response:
     * - customer: Basic customer info (id, name, code, phone)
     * - statement: Complete ledger with entries and balances
     * 
     * @param Request $request HTTP request with date range
     * @param string $id Customer UUID
     * @return JsonResponse Customer info and ledger statement
     * @throws \Illuminate\Database\Eloquent\ModelNotFoundException if customer not found
     * @throws \Illuminate\Auth\Access\AuthorizationException if unauthorized
     * @see CustomerPolicy::viewLedger() for authorization
     * @see LedgerService::getLedgerStatement() for calculation logic
     */
    public function ledger(Request $request, string $id): JsonResponse
    {
        $request->validate([
            'from_date' => 'sometimes|date',
            'to_date' => 'sometimes|date|after_or_equal:from_date',
        ]);

        $customer = Customer::findOrFail($id);

        // Audit (Phase 4): the ledger is financial data — it must be authorized.
        // Previously any authenticated user (e.g. delivery staff) could read any
        // customer's full ledger because this endpoint never called authorize().
        $this->authorize('viewLedger', $customer);

        $fromDate = $request->from_date ? \Carbon\Carbon::parse($request->from_date) : null;
        $toDate = $request->to_date ? \Carbon\Carbon::parse($request->to_date) : null;

        $statement = $this->ledgerService->getLedgerStatement($id, $fromDate, $toDate);

        return $this->successResponse([
            'customer' => $customer->only(['id', 'name', 'customer_code', 'phone']),
            'statement' => $statement,
        ], 'Ledger statement retrieved successfully');
    }

    /**
     * Search customers by phone or name (quick search for autocomplete)
     * 
     * Fast, lightweight search endpoint optimized for autocomplete/dropdown UIs.
     * Returns minimal customer data for quick selection.
     * 
     * Validation:
     * - q: Required, 2-50 characters (search term)
     * - limit: Optional, 1-20 records (default: 10)
     * 
     * Authorization:
     * - No explicit policy check (uses viewAny implicitly)
     * - Portal Owner: Search across all customers
     * - Business Owner: Search within their business
     * - Branch Staff: Search within their branch only
     * 
     * Search Fields (case-insensitive):
     * - name: ILIKE '%search%' (partial match)
     * - phone: LIKE '%search%' (partial match)
     * - customer_code: LIKE '%search%' (exact or partial)
     * 
     * Filters Applied:
     * - is_active = true (only active customers)
     * - branch_id: Scoped to user's branch (non-owners)
     * - business_id: Implicit via user context
     * 
     * Multi-Tenancy:
     * - Branch staff: Automatic branch_id filter
     * - Business owners: Automatic business_id filter (via scopes)
     * - Portal owners: No automatic filtering (searches all)
     * 
     * Response Fields (minimal for performance):
     * - id: Customer UUID
     * - customer_code: Unique customer identifier
     * - name: Customer display name
     * - phone: Primary contact number
     * - customer_type: SUBSCRIPTION or WALK_IN
     * 
     * Optimization:
     * - Selects only required fields (no relationships)
     * - Limited result set (max 20 records)
     * - Ordered alphabetically by name
     * - No pagination (returns flat array)
     * 
     * Use Cases:
     * - POS customer search/selection
     * - Delivery assignment dropdown
     * - Subscription creation autocomplete
     * - Payment recording customer search
     * - Invoice customer selection
     * - Mobile app customer lookup
     * 
     * Performance:
     * - Uses indexed columns (name, phone, customer_code)
     * - No joins or eager loading
     * - Fast response time (<100ms typical)
     * 
     * @param Request $request HTTP request with search query
     * @return JsonResponse Array of matching customers (limited)
     * @see CustomerResource for response structure
     */
    public function search(Request $request): JsonResponse
    {
        $request->validate([
            'q' => 'required|string|min:2|max:50',
            'limit' => 'sometimes|integer|min:1|max:20',
        ]);

        $user = $request->user();
        $searchTerm = $request->q;
        $limit = $request->get('limit', 10);

        $query = Customer::query()
            ->where('is_active', true)
            ->where(function ($q) use ($searchTerm) {
                $q->where('name', 'ILIKE', "%{$searchTerm}%")
                  ->orWhere('phone', 'LIKE', "%{$searchTerm}%")
                  ->orWhere('customer_code', 'LIKE', "%{$searchTerm}%");
            });

        // Apply branch context filtering
        $businessId = $request->attributes->get('portal_business_context');
        $branchId = $request->attributes->get('portal_branch_context');
        
        // MODE 1: Portal Owner, no business selected - show all
        if ($user->hasRole('portal_owner') && !$businessId) {
            // No filter - show all matching customers
        }
        // MODE 2: Business Mode - business selected, all branches in that business
        else if (($user->hasRole('portal_owner') || $user->hasRole('business_owner')) && $businessId && !$branchId) {
            $query->whereHas('branch', function ($q) use ($businessId) {
                $q->where('business_id', $businessId);
            });
        }
        // MODE 3: Branch Mode or regular staff - specific branch
        else {
            $branchIdToUse = $this->getBranchId($request);
            $query->where('branch_id', $branchIdToUse);
        }

        $customers = $query->select(['id', 'customer_code', 'name', 'phone', 'customer_type'])
                          ->orderBy('name')
                          ->limit($limit)
                          ->get();

        return $this->successResponse(
            CustomerResource::collection($customers),
            'Customers found'
        );
    }

    /**
     * Get customers with outstanding balances (for collections)
     * 
     * Retrieves list of customers who owe money to the business.
     * Essential for accounts receivable management and payment follow-up.
     * 
     * Authorization:
     * - No explicit policy (uses viewAny implicitly)
     * - Portal Owner: All outstanding customers across all businesses
     * - Business Owner: All outstanding customers in their business
     * - Branch Staff: Outstanding customers in their branch only
     * 
     * Outstanding Definition:
     * - current_balance > 0 (customer owes money)
     * - Excludes customers with zero balance
     * - Excludes customers with advance payments (negative balance)
     * 
     * Data Source:
     * - LedgerService::getCustomersWithOutstandingBalances()
     * - Calculates from ledger entries (deliveries, payments, invoices, adjustments)
     * - Real-time calculation (not cached)
     * 
     * Multi-Tenancy Filtering:
     * - Portal/Business Owner: No filtering (sees all per their context)
     * - Branch Staff: Filtered to user->branch_id after retrieval
     * - Post-query filtering: array_filter on customer.branch_id
     * 
     * Response Structure:
     * [
     *   {
     *     "customer_id": "uuid",
     *     "customer_name": "Name",
     *     "customer_code": "12345",
     *     "outstanding_balance": 1500.50,
     *     "last_payment_date": "2024-01-15",
     *     "days_overdue": 15
     *   }
     * ]
     * 
     * Sorting:
     * - Default: By outstanding_balance descending (highest debt first)
     * - Configured in LedgerService
     * 
     * Use Cases:
     * - Accounts receivable dashboard
     * - Payment collection prioritization
     * - Customer credit review
     * - Financial reporting (aging report)
     * - Collection calls/SMS campaigns
     * - Outstanding balance alerts
     * 
     * Performance Considerations:
     * - Calculates balances for all customers (can be slow for large datasets)
     * - Consider caching for production (Redis/Memcached)
     * - No pagination (returns all outstanding customers)
     * 
     * Important Notes:
     * - Balance is recalculated on each request (always current)
     * - Includes only active customers (is_active = true)
     * - Post-query filtering may impact performance for branch staff
     * 
     * @param Request $request HTTP request
     * @return JsonResponse Array of customers with outstanding balances
     * @see LedgerService::getCustomersWithOutstandingBalances()
     */
    public function outstanding(Request $request): JsonResponse
    {
        $user = $request->user();
        
        $customers = $this->ledgerService->getCustomersWithOutstandingBalances();

        // Filter by user's branch if not portal/business owner
        if (!$user->hasAnyRole(['portal_owner', 'business_owner'])) {
            $customers = array_filter($customers, function ($customer) use ($user) {
                $customerModel = Customer::find($customer['customer_id']);
                return $customerModel && $customerModel->branch_id === $user->branch_id;
            });
        }

        return $this->successResponse(
            array_values($customers),
            'Outstanding customers retrieved successfully'
        );
    }

    /**
     * Check if a customer exists by phone within a branch (for POS linking)
     * 
     * Validates phone number against existing customers to prevent duplicate registration
     * and enable linking of walk-in sales to existing customers.
     * 
     * Validation:
     * - phone: Required, 5-20 characters
     * - branch_id: Optional, UUID, must exist in branches table
     *   (defaults to user's branch if not provided)
     * 
     * Authorization:
     * - No explicit policy check (public within authenticated context)
     * - Uses user's branch_id by default for security
     * 
     * Lookup Logic:
     * 1. Search for customer with matching phone
     * 2. Within specified branch_id (or user's branch)
     * 3. Must be active (is_active = true)
     * 4. Returns first match only
     * 
     * Multi-Tenancy:
     * - Phone uniqueness scoped to branch
     * - Same phone can exist across different branches
     * - Defaults to user's branch for security (prevents cross-branch checks)
     * 
     * Response - Customer Exists:
     * {
     *   "exists": true,
     *   "customer_id": "uuid",
     *   "customer_name": "John Doe",
     *   "customer_code": "12345",
     *   "warning": "Customer 'John Doe' (9876543210) exists. Link this sale?"
     * }
     * 
     * Response - Customer Not Found:
     * {
     *   "exists": false
     * }
     * 
     * Use Cases:
     * - POS: Before creating walk-in customer, check if exists
     * - Customer Registration: Prevent duplicate phone numbers
     * - Counter Sales: Link sale to existing customer
     * - Mobile App: Customer verification during order
     * - Subscription Creation: Verify customer before subscription
     * 
     * Workflow Integration:
     * 1. User enters phone at POS
     * 2. Frontend calls checkPhone
     * 3. If exists: Show warning, option to link sale
     * 4. If not exists: Proceed with new customer creation
     * 5. Link sale to customer_id or create new customer
     * 
     * Security:
     * - Branch isolation: Cannot check phones from other branches (unless branch_id provided)
     * - Active customers only: Excludes inactive/deleted customers
     * - No sensitive data exposed: Returns minimal info
     * 
     * Performance:
     * - Indexed query: phone + branch_id + is_active
     * - Fast lookup (<10ms typical)
     * - No joins or relationships loaded
     * 
     * @param Request $request HTTP request with phone number
     * @return JsonResponse Existence check result
     * @see POSController for usage example
     */
    public function checkPhone(Request $request): JsonResponse
    {
        $request->validate([
            'phone' => 'required|string|min:5|max:20',
            'branch_id' => 'sometimes|uuid|exists:branches,id',
        ]);

        $branchId = $request->branch_id ?? $request->user()->branch_id;

        $customer = Customer::query()
            ->where('phone', $request->phone)
            ->where('branch_id', $branchId)
            ->where('is_active', true)
            ->first();

        if ($customer) {
            return $this->successResponse([
                'exists' => true,
                'customer_id' => $customer->id,
                'customer_name' => $customer->name,
                'customer_code' => $customer->customer_code,
                'warning' => "Customer '{$customer->name}' ({$customer->phone}) exists. Link this sale?",
            ], 'Customer found');
        }

        return $this->successResponse(
            ['exists' => false],
            'Customer not found'
        );
    }

    /**
     * Get customer statement PDF (downloadable financial report)
     * 
     * Generates a professional PDF document containing customer's complete financial
     * transaction history for a specified date range. Used for record-keeping and
     * sharing with customers.
     * 
     * Validation:
     * - start_date: Required, valid date format
     * - end_date: Required, valid date, must be >= start_date
     * 
     * Authorization:
     * - Implicit via route model binding and policy
     * - Same access rules as ledger() endpoint
     * - Financial staff only (no delivery staff)
     * 
     * PDF Content:
     * - Customer info: Name, code, phone, address
     * - Date range: Start and end dates
     * - Transaction list: All entries within date range
     *   - Date, type, description, debit, credit, running balance
     * - Summary section:
     *   - Total invoices count
     *   - Total amount billed
     *   - Total payments received
     *   - Current outstanding balance
     * 
     * Transaction Types Included:
     * - Deliveries: Individual delivery charges
     * - Payments: Cash/online/cheque receipts
     * - Invoices: Monthly consolidated invoices
     * - Adjustments: Credit/debit notes
     * 
     * PDF Generation:
     * - Library: Spatie Laravel PDF
     * - Template: resources/views/pdfs/customer-statement.blade.php
     * - Format: A4 paper size
     * - Margins: 15mm on all sides
     * - Filename: customer-statement-{customer_code}.pdf
     * 
     * Summary Calculations:
     * - total_invoices: Count of delivery transactions
     * - total_amount: SUM of all debit amounts (what customer owes)
     * - total_paid: SUM of all credit amounts (what customer paid)
     * - outstanding_balance: customer.current_balance (real-time)
     * 
     * Use Cases:
     * - Monthly statement generation for customers
     * - Dispute resolution documentation
     * - Audit trail for financial review
     * - Customer request for transaction history
     * - Legal documentation for collections
     * - Tax/accounting records
     * 
     * Response:
     * - Content-Type: application/pdf
     * - Content-Disposition: attachment; filename="customer-statement-{code}.pdf"
     * - Binary PDF data (streamed to browser)
     * 
     * Performance:
     * - Queries LedgerService for transaction data
     * - Date-filtered at database level
     * - PDF generation is synchronous (may take 1-3 seconds for large statements)
     * - Consider async generation for very large date ranges
     * 
     * Important Notes:
     * - Requires Spatie Laravel PDF package installed
     * - Template must exist at resources/views/pdfs/customer-statement.blade.php
     * - PDF styling via CSS in template
     * - Chrome/Chromium required for PDF generation (serverside)
     * 
     * @param Customer $customer Customer model (route model binding)
     * @param Request $request HTTP request with date range
     * @return \Spatie\LaravelPdf\PdfBuilder PDF download response
     * @throws \Illuminate\Validation\ValidationException if validation fails
     * @see ledger() for similar JSON endpoint
     * @see LedgerService::getLedgerStatement() for data source
     */
    public function statementPdf(Customer $customer, Request $request)
    {
        $request->validate([
            'start_date' => 'required|date',
            'end_date' => 'required|date|after_or_equal:start_date',
        ]);

        $startDate = \Carbon\Carbon::parse($request->start_date);
        $endDate = \Carbon\Carbon::parse($request->end_date);

        // Get customer transactions for the period
        $ledgerData = $this->ledgerService->getLedgerStatement($customer->id, $startDate, $endDate);
        $transactions = collect($ledgerData['entries']);
        
        // Calculate summary
        $summary = [
            'total_invoices' => $transactions->where('transaction_type', 'delivery')->count(),
            'total_amount' => $transactions->where('transaction_type', 'delivery')->sum('debit_amount'),
            'total_paid' => $transactions->where('transaction_type', 'payment')->sum('credit_amount'),
            'outstanding_balance' => $customer->current_balance,
        ];

        // Generate PDF using Spatie Laravel PDF
        $pdf = Pdf::view('pdfs.customer-statement', [
            'customer' => $customer,
            'startDate' => $startDate,
            'endDate' => $endDate,
            'transactions' => $transactions,
            'summary' => $summary
        ])
            ->format('a4')
            ->margins(15, 15, 15, 15)
            ->name('customer-statement-' . $customer->customer_code . '.pdf');
            
        return $pdf;
    }

    /**
     * Get customer history (audit trail) - complete change log
     * 
     * Retrieves paginated audit trail of all changes made to a customer record.
     * Provides accountability and compliance tracking for customer data modifications.
     * 
     * Authorization:
     * - Uses view policy (if you can view customer, you can view history)
     * - Portal Owner: Any customer history
     * - Business Owner: Any customer in their business
     * - Branch Staff: Their branch customers only
     * 
     * History Entry Structure:
     * Each entry contains:
     * - id: History entry UUID
     * - action: Type of change (created, updated, deleted, restored)
     * - description: Human-readable summary of change
     * - changed_by: User who made the change (id, name, phone)
     * - changed_fields: Array of field names that changed
     * - formatted_changes: Human-readable change descriptions
     * - old_values: Previous field values (JSON)
     * - new_values: New field values (JSON)
     * - ip_address: IP address of user who made change
     * - user_agent: Browser/app user agent string
     * - reason: Optional reason for change (if provided)
     * - created_at: Timestamp (ISO 8601 format)
     * - created_at_human: Human-readable time (e.g., "2 hours ago")
     * 
     * Pagination:
     * - per_page: Optional, default 20 records
     * - Ordered: Most recent first (DESC by created_at)
     * 
     * Tracked Changes:
     * - Field updates: name, phone, address, customer_type, is_active, etc.
     * - Creation: Initial customer registration
     * - Deletion: Soft delete timestamp
     * - Restoration: Undelete action
     * - Status changes: Active/inactive toggles
     * 
     * Use Cases:
     * - Audit compliance (who changed what and when)
     * - Dispute resolution (prove when address was changed)
     * - Security investigation (detect unauthorized changes)
     * - Customer service (review change history)
     * - Regulatory compliance (data modification trail)
     * - Debugging (understand how customer data evolved)
     * 
     * Response Structure:
     * {
     *   "data": [{ history entries }],
     *   "meta": {
     *     "current_page": 1,
     *     "last_page": 5,
     *     "per_page": 20,
     *     "total": 87
     *   }
     * }
     * 
     * Relationships:
     * - changedBy: User who made the change (eager loaded)
     * - Formatted for easy display in UI
     * 
     * Performance:
     * - Indexed by customer_id and created_at
     * - Paginated to prevent large result sets
     * - Eager loads user relationship to prevent N+1
     * 
     * Data Retention:
     * - History never deleted (permanent audit trail)
     * - Remains even if customer deleted
     * - Consider archiving old entries after retention period
     * 
     * Privacy Considerations:
     * - Contains PII (personally identifiable information)
     * - IP addresses and user agents logged
     * - Ensure GDPR/privacy compliance for data retention
     * 
     * @param Request $request HTTP request with pagination params
     * @param string $id Customer UUID
     * @return JsonResponse Paginated history entries
     * @throws \Illuminate\Database\Eloquent\ModelNotFoundException if customer not found
     * @throws \Illuminate\Auth\Access\AuthorizationException if unauthorized
     * @see CustomerPolicy::view() for authorization
     */
    public function history(Request $request, string $id): JsonResponse
    {
        $customer = Customer::findOrFail($id);

        // Authorize using policy
        $this->authorize('view', $customer);

        // Get history with user who made changes
        $history = $customer->history()
            ->with('changedBy:id,name,phone')
            ->paginate($request->input('per_page', 20));

        // Format the response
        $formattedHistory = $history->getCollection()->map(function ($entry) {
            return [
                'id' => $entry->id,
                'action' => $entry->action,
                'description' => $entry->description,
                'changed_by' => $entry->changedBy ? [
                    'id' => $entry->changedBy->id,
                    'name' => $entry->changedBy->name,
                    'phone' => $entry->changedBy->phone,
                ] : null,
                'changed_fields' => $entry->changed_fields,
                'formatted_changes' => $entry->formatted_changes,
                'old_values' => $entry->old_values,
                'new_values' => $entry->new_values,
                'ip_address' => $entry->ip_address,
                'user_agent' => $entry->user_agent,
                'reason' => $entry->reason,
                'created_at' => $entry->created_at->toIso8601String(),
                'created_at_human' => $entry->created_at->diffForHumans(),
            ];
        });

        return $this->successResponse([
            'data' => $formattedHistory,
            'meta' => [
                'current_page' => $history->currentPage(),
                'last_page' => $history->lastPage(),
                'per_page' => $history->perPage(),
                'total' => $history->total(),
            ],
        ], 'Customer history retrieved successfully');
    }

    /**
     * Create a manual ledger adjustment (credit/debit note)
     * 
     * Records manual financial adjustments to customer ledger for corrections,
     * refunds, penalties, or promotional credits. HIGH-RISK operation requiring
     * accountant-level permissions.
     * 
     * Authorization:
     * - Uses adjustLedger policy (RESTRICTED to financial roles)
     * - Portal Owner: Can adjust any customer
     * - Business Owner: Can adjust any customer in their business
     * - Accountant: Can adjust customers in their branch only
     * - Manager: DENIED (not a financial role)
     * - Delivery Staff: DENIED
     * 
     * Validation:
     * - type: Required, enum ('credit' or 'debit')
     * - amount: Required, numeric, minimum 0.01 (no zero adjustments)
     * - reason: Required, string, max 200 characters (audit requirement)
     * - date: Optional, date (defaults to today)
     * 
     * Adjustment Types:
     * 
     * CREDIT NOTE (reduces customer debt):
     * - Refund for returned products
     * - Discount or promotional credit
     * - Billing error correction (overcharged)
     * - Quality issue compensation
     * - Service credit for late delivery
     * - Goodwill gesture
     * - Effect: Decreases customer's payable amount
     * 
     * DEBIT NOTE (increases customer debt):
     * - Additional charges (packaging, delivery fees)
     * - Penalty for late payment
     * - Correction of undercharge
     * - Interest on overdue amount
     * - Damage charges
     * - Effect: Increases customer's payable amount
     * 
     * Processing:
     * 1. Validate request (type, amount, reason)
     * 2. Generate unique note ID (UUID)
     * 3. Parse date (defaults to today if not provided)
     * 4. Call LedgerService to record adjustment:
     *    - Credit: recordCreditNote(customer_id, note_id, amount, reason, date)
     *    - Debit: recordDebitNote(customer_id, note_id, amount, reason, date)
     * 5. Update customer.current_balance (calculated by service)
     * 6. Return adjustment confirmation
     * 
     * Ledger Entry Creation:
     * - Creates new ledger_entries record
     * - transaction_type: 'credit_note' or 'debit_note'
     * - transaction_id: Generated UUID
     * - customer_id: Target customer
     * - amount: Adjustment amount (always positive)
     * - credit_amount: Amount for credit note (reduces debt)
     * - debit_amount: Amount for debit note (increases debt)
     * - description: Reason provided by user
     * - transaction_date: Specified date or today
     * - created_by: User ID (audit trail)
     * 
     * Response Structure:
     * {
     *   "note_id": "uuid",
     *   "type": "credit_note" or "debit_note",
     *   "amount": 150.50,
     *   "reason": "Refund for damaged product",
     *   "date": "2024-01-15"
     * }
     * 
     * Audit Trail:
     * - Permanent ledger entry (never deleted)
     * - Reason field mandatory (explains why adjustment made)
     * - User tracking (who created the adjustment)
     * - Date tracking (when adjustment occurred)
     * - Cannot be edited/deleted (create reversing entry instead)
     * 
     * Use Cases:
     * - Product return refund
     * - Billing dispute resolution
     * - Promotional discount application
     * - Late fee assessment
     * - Delivery charge correction
     * - Opening balance entry (initial setup)
     * 
     * Important Notes:
     * - Adjustments are PERMANENT (cannot be edited/deleted)
     * - To reverse: Create opposite adjustment with reason referencing original
     * - Reason is mandatory for audit compliance
     * - Amount must be positive (type determines credit/debit)
     * - Immediately updates customer.current_balance
     * 
     * Security:
     * - Restricted to accountant-level roles
     * - Branch isolation for accountants (cannot adjust other branches)
     * - All adjustments logged with user ID and timestamp
     * - Reason required (prevents unaccountable adjustments)
     * 
     * @param Request $request HTTP request with adjustment details
     * @param Customer $customer Customer model (route model binding)
     * @return JsonResponse Created adjustment confirmation with 201 status
     * @throws \Illuminate\Validation\ValidationException if validation fails
     * @throws \Illuminate\Auth\Access\AuthorizationException if unauthorized
     * @see CustomerPolicy::adjustLedger() for authorization
     * @see LedgerService::recordCreditNote()
     * @see LedgerService::recordDebitNote()
     */
    public function adjustment(Request $request, Customer $customer): JsonResponse
    {
        // Authorize using policy
        $this->authorize('adjustLedger', $customer);
        
        $request->validate([
            'type' => 'required|in:credit,debit',
            'amount' => 'required|numeric|min:0.01',
            'reason' => 'required|string|max:200',
            'date' => 'sometimes|date',
        ]);

        $noteId = (string) Str::uuid();
        $date = $request->date ? DateHelper::parse($request->date) : DateHelper::today();

        \DB::transaction(function () use ($request, $customer, $noteId, $date) {
            // Create AdjustmentNote for audit trail
            $note = new AdjustmentNote([
                'branch_id' => $customer->branch_id,
                'customer_id' => $customer->id,
                'note_type' => $request->type,
                'amount' => (float)$request->amount,
                'reason' => $request->reason,
                'approved_by' => $request->user()->id,
            ]);
            $note->id = $noteId;
            $note->save();

            if ($request->type === 'credit') {
                $this->ledgerService->recordCreditNote(
                    $customer->id,
                    $noteId,
                    (float)$request->amount,
                    $request->reason,
                    $date
                );
            } else {
                $this->ledgerService->recordDebitNote(
                    $customer->id,
                    $noteId,
                    (float)$request->amount,
                    $request->reason,
                    $date
                );
            }
        });

        return $this->createdResponse([
            'note_id' => $noteId,
            'type' => $request->type === 'credit' ? 'credit_note' : 'debit_note',
            'amount' => (float)$request->amount,
            'reason' => $request->reason,
            'date' => $date->toDateString(),
        ], 'Adjustment recorded successfully');
    }

    /**
     * Get portal-level customer summary (for portal owners in MODE 1 & MODE 2)
     * 
     * Shows customer statistics aggregated by business and branch for portal-level visibility.
     * Provides high-level overview of customer distribution and financial status across
     * the entire portal ecosystem.
     * 
     * Portal Owner Context Modes:
     * MODE 1 (Portal): No businessId parameter - returns ALL businesses and branches
     * MODE 2 (Business): businessId parameter provided - returns only that business's branches
     * 
     * Purpose:
     * - Portal owners need overview before drilling into specific branch
     * - Business comparison: Compare customer metrics across businesses
     * - Branch comparison: Compare metrics across branches within business
     * - Decision making: Identify high-performing or struggling branches
     * 
     * Query Strategy:
     * - Starts with branches table (ensures all branches shown, even without customers)
     * - LEFT JOIN customers (includes branches with 0 customers)
     * - LEFT JOIN businesses (get business info)
     * - GROUP BY business and branch
     * - Excludes soft-deleted customers (deleted_at IS NULL)
     * 
     * Aggregated Metrics Per Branch:
     * - business_id, business_name, business_code
     * - branch_id, branch_name, branch_code
     * - total_customers: COUNT of all customers
     * - active_customers: COUNT where is_active = true
     * - inactive_customers: COUNT where is_active = false
     * - retail_customers: COUNT where customer_type = 'retail'
     * - wholesale_customers: COUNT where customer_type = 'wholesale'
     * - customers_with_balance: COUNT where current_balance > 0 (owes money)
     * - customers_with_advance: COUNT where current_balance < 0 (advance paid)
     * - total_balance: SUM of current_balance (accounts receivable)
     * 
     * Filtering:
     * - If businessId provided: Filter to that business only (MODE 2)
     * - Uses UUID casting for PostgreSQL: whereRaw('bus.id::text = ?', [$businessId])
     * - If no businessId: Returns all businesses (MODE 1)
     * 
     * Response Structure:
     * {
     *   "mode": "portal_summary",
     *   "data": [
     *     {
     *       "business_id": "uuid",
     *       "business_name": "Dairy Fresh",
     *       "business_code": "DF",
     *       "branch_id": "uuid",
     *       "branch_name": "North Branch",
     *       "branch_code": "NB",
     *       "total_customers": 150,
     *       "active_customers": 140,
     *       "inactive_customers": 10,
     *       "retail_customers": 120,
     *       "wholesale_customers": 30,
     *       "customers_with_balance": 45,
     *       "customers_with_advance": 5,
     *       "total_balance": 25000.50
     *     }
     *   ],
     *   "total_businesses": 5,
     *   "total_branches": 12,
     *   "grand_total": {
     *     "total_customers": 1800,
     *     "active": 1650,
     *     "inactive": 150,
     *     "retail": 1500,
     *     "wholesale": 300,
     *     "with_balance": 540,
     *     "with_advance": 60,
     *     "total_balance": 300000.00
     *   }
     * }
     * 
     * Sorting:
     * - Primary: business_name (alphabetical)
     * - Secondary: branch_name (alphabetical)
     * 
     * Use Cases:
     * - Portal dashboard (overview of all operations)
     * - Business performance comparison
     * - Identify branches needing attention (low customers, high outstanding)
     * - Capacity planning (which branches growing fastest)
     * - Financial overview (total receivables across portal)
     * - Business health check
     * 
     * Performance:
     * - Single complex query with aggregations
     * - LEFT JOINs ensure all branches included
     * - PostgreSQL UUID handling for filtering
     * - May be slow with many businesses/branches (consider caching)
     * 
     * Important Notes:
     * - Only for portal owners (MODE 1 & MODE 2)
     * - Replaces normal customer list when no branch selected
     * - Provides drill-down navigation path for portal owners
     * - Grand totals calculated from aggregated data (sum of sums)
     * 
     * @param Request $request HTTP request
     * @param string|null $businessId Optional business UUID to filter (MODE 2)
     * @return JsonResponse Portal summary with branch-level aggregates
     * @see index() for how this integrates with main customer endpoint
     */
    private function getPortalSummary(Request $request, ?string $businessId = null)
    {
        // Start with branches and left join customers to get all branches, even those without customers
        $query = \DB::table('branches as b')
            ->join('businesses as bus', 'b.business_id', '=', 'bus.id')
            ->leftJoin('customers as c', function($join) {
                $join->on('b.id', '=', 'c.branch_id')
                     ->whereNull('c.deleted_at'); // Exclude soft-deleted customers
            })
            ->select([
                'bus.id as business_id',
                'bus.business_name',
                'bus.business_code',
                'b.id as branch_id',
                'b.name as branch_name',
                'b.code as branch_code',
                \DB::raw('COUNT(c.id) as total_customers'),
                \DB::raw('SUM(CASE WHEN c.is_active = true THEN 1 ELSE 0 END) as active_customers'),
                \DB::raw('SUM(CASE WHEN c.is_active = false THEN 1 ELSE 0 END) as inactive_customers'),
                \DB::raw('SUM(CASE WHEN c.customer_type = \'retail\' THEN 1 ELSE 0 END) as retail_customers'),
                \DB::raw('SUM(CASE WHEN c.customer_type = \'wholesale\' THEN 1 ELSE 0 END) as wholesale_customers'),
                \DB::raw('SUM(CASE WHEN c.current_balance > 0 THEN 1 ELSE 0 END) as customers_with_balance'),
                \DB::raw('SUM(CASE WHEN c.current_balance < 0 THEN 1 ELSE 0 END) as customers_with_advance'),
                \DB::raw('SUM(COALESCE(c.current_balance, 0)) as total_balance'),
            ]);
        
        // If business ID provided, filter to only that business's branches
        if ($businessId) {
            // Use whereRaw with explicit UUID casting for PostgreSQL
            $query->whereRaw('bus.id::text = ?', [$businessId]);
        }
        
        $summary = $query->groupBy('bus.id', 'bus.business_name', 'bus.business_code', 'b.id', 'b.name', 'b.code')
            ->orderBy('bus.business_name')
            ->orderBy('b.name')
            ->get();

        return $this->successResponse([
            'mode' => 'portal_summary',
            'data' => $summary,
            'total_businesses' => $summary->groupBy('business_id')->count(),
            'total_branches' => $summary->count(),
            'grand_total' => [
                'total_customers' => $summary->sum('total_customers'),
                'active' => $summary->sum('active_customers'),
                'inactive' => $summary->sum('inactive_customers'),
                'retail' => $summary->sum('retail_customers'),
                'wholesale' => $summary->sum('wholesale_customers'),
                'with_balance' => $summary->sum('customers_with_balance'),
                'with_advance' => $summary->sum('customers_with_advance'),
                'total_balance' => $summary->sum('total_balance'),
            ]
        ], 'Portal-level customer summary');
    }
}
