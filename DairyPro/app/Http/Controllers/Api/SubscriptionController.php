<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Traits\ApiResponse;
use App\Http\Resources\SubscriptionResource;
use App\Models\Subscription;
use App\Models\Customer;
use App\Models\ProductVariant;
use App\Models\ProductPrice;
use App\Traits\ValidateBranchContext;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;

/**
 * SubscriptionController - Manages recurring customer subscriptions
 * 
 * Subscriptions are CORE to dairy operations - automatically generating daily deliveries
 * based on customer preferences and schedules.
 * 
 * Schedule Types:
 * - daily: Every day
 * - alternate: Every other day
 * - interval: Every N days (3-7)
 * - weekly_once/twice/thrice: Specific days per week
 * - custom: User-selected days
 * 
 * Billing Types: prepaid, pay_per_parcel, postpaid
 * Price Types: retail, wholesale
 * 
 * Authorization: Managers create/modify, counter staff read-only.
 * Multi-Tenancy: Branch-scoped, business_id enforced.
 * 
 * @package App\Http\Controllers\Api
 * @see App\Models\Subscription
 * @see App\Policies\SubscriptionPolicy
 */
class SubscriptionController extends Controller
{
    use ApiResponse, ValidateBranchContext;

    /**
     * Create new subscription for recurring customer deliveries
     * 
     * Registers a new subscription that automatically generates daily/weekly deliveries
     * based on the configured schedule. CORE operation for dairy business automation.
     * 
     * Authorization:
     * - Uses create policy (SubscriptionPolicy::create)
     * - Portal Owner: Can create for any branch
     * - Business Owner: Can create for any branch in business
     * - Manager: Can create for their branch customers
     * - Counter Staff: DENIED (read-only)
     * - Accountant: DENIED (not operational role)
     * 
     * Validation Rules:
     * - customer_id: Required, UUID, must exist (must be active customer)
     * - product_variant_id: Required, UUID, product to deliver
     * - package_quantity: Required, integer, min 1 (e.g., 2 packets)
     * - billing_type: Required, enum (prepaid, pay_per_parcel, postpaid)
     * - delivery_schedule_type: Required, enum (daily, alternate, interval, weekly_once, weekly_twice, weekly_thrice, custom)
     * - interval_days: Required if schedule=interval, 3-7 days
     * - delivery_slot: Required, enum (morning, evening)
     * - price_type: Required, enum (retail, wholesale)
     * - delivery_days: Required for alternate/custom/weekly schedules, boolean array
     * - excluded_dates: Optional, array of dates to skip
     * - start_date: Required, date, must be >= today
     * - end_date: Optional, date, must be > start_date
     * - auto_renew: Optional, boolean (auto-extend subscription)
     * 
     * Schedule Types:
     * DAILY: Every single day (all 7 days selected)
     * ALTERNATE: Every other day starting from first selected day
     * INTERVAL: Every N days (3-7), uses interval_days field
     * WEEKLY_ONCE: 1 specific day per week (e.g., Monday)
     * WEEKLY_TWICE: 2 specific days per week (e.g., Monday + Thursday)
     * WEEKLY_THRICE: 3 specific days per week
     * CUSTOM: User-selected days (any combination)
     * 
     * Delivery Days Validation:
     * - alternate: Min 1 day selected (starting point)
     * - weekly_once: Exactly 1 day
     * - weekly_twice: Exactly 2 days
     * - weekly_thrice: Exactly 3 days
     * - custom: Min 1 day
     * - daily: Auto-sets all 7 days
     * - interval: Doesn't use delivery_days
     * 
     * Duplicate Prevention:
     * - Checks for existing active subscription
     * - Same customer + product + delivery_slot = duplicate
     * - Returns 422 if duplicate found
     * - Rationale: Avoid confusion and delivery duplication
     * 
     * Auto-Set Fields:
     * - delivery_base_type: 'date_based' or 'day_based' (based on schedule_type)
     * - business_id: From authenticated user
     * - branch_id: From authenticated user
     * - is_active: true (default)
     * - is_paused: false (default)
     * 
     * Multi-Tenancy:
     * - branch_id: Auto-assigned from user (cannot create for other branch)
     * - business_id: Auto-assigned from user
     * - Customer must belong to same branch (implicit check)
     * 
     * Transaction Safety:
     * - Wrapped in DB transaction
     * - Ensures atomicity (create subscription + log activity)
     * - Rolls back on any error
     * 
     * Activity Logging:
     * - Calls subscription.logCreation()
     * - Records who created, when, IP, user agent
     * - Audit trail for compliance
     * 
     * Relationships Loaded:
     * - customer: Customer details
     * - productVariant: Product details
     * 
     * Use Cases:
     * - New customer onboarding
     * - Customer wants daily milk delivery
     * - Weekly grocery subscription
     * - Alternate day yogurt delivery
     * - Custom schedule for specific days
     * 
     * Important Notes:
     * - Start generating deliveries from start_date
     * - Automated delivery generation via scheduled job
     * - Can be paused/resumed later
     * - Can update schedule without creating new subscription
     * - Excluded dates honored (skips delivery on those dates)
     * 
     * @param Request $request HTTP request with subscription details
     * @return \Illuminate\Http\JsonResponse Created subscription (201)
     * @throws \Illuminate\Validation\ValidationException if validation fails
     * @throws \Illuminate\Auth\Access\AuthorizationException if unauthorized
     * @see SubscriptionPolicy::create() for authorization
     * @see SubscriptionResource for response structure
     */
    public function store(Request $request)
    {
        // Validate branch context is set
        $this->validateBranchContextRequired($request);
        
        // Authorize - check if user can manage subscriptions
        $this->authorize('create', Subscription::class);
        
        // Backward compatibility for older tests/clients
        if (!$request->has('package_quantity') && $request->has('quantity')) {
            $qty = (float) $request->input('quantity');
            $request->merge(['package_quantity' => max(1, (int) round($qty))]);
        }
        if (!$request->has('delivery_schedule_type')) {
            $request->merge([
                'delivery_schedule_type' => $request->has('delivery_days') ? 'custom' : 'daily',
            ]);
        }
        if (!$request->has('price_type')) {
            $request->merge(['price_type' => 'retail']);
        }

        $validator = Validator::make($request->all(), [
            'customer_id' => 'required|uuid|exists:customers,id',
            'product_variant_id' => 'required|uuid|exists:product_variants,id',
            'package_quantity' => 'required|integer|min:1',
            'billing_type' => ['required', Rule::in(['prepaid', 'pay_per_parcel', 'postpaid'])],
            'delivery_schedule_type' => ['required', Rule::in(['daily', 'alternate', 'interval', 'weekly_once', 'weekly_twice', 'weekly_thrice', 'custom'])],
            'interval_days' => ['nullable', 'required_if:delivery_schedule_type,interval', 'integer', 'min:3', 'max:7'],
            'delivery_slot' => ['required', Rule::in(['morning', 'evening'])],
            'price_type' => ['required', Rule::in(['retail', 'wholesale'])],
            'delivery_days' => 'required_if:delivery_schedule_type,alternate,custom,weekly_once,weekly_twice,weekly_thrice|array',
            'delivery_days.*' => 'boolean',
            'excluded_dates' => 'array',
            'excluded_dates.*' => 'date',
            'start_date' => 'required|date|after_or_equal:today',
            'end_date' => 'nullable|date|after:start_date',
            'auto_renew' => 'boolean',
        ]);

        if ($validator->fails()) {
            return $this->validationErrorResponse($validator->errors()->toArray());
        }

        // Custom validation for delivery days based on schedule type
        $deliveryDays = $request->delivery_days ?? [];
        $scheduleType = $request->delivery_schedule_type;
        $selectedDaysCount = count(array_filter($deliveryDays));

        switch ($scheduleType) {
            case 'interval':
            case 'alternate':
                // Interval and alternate schedules are DATE-BASED (calculated from start_date)
                // They don't use delivery_days selection - deliveries happen every N days from start
                break;

            case 'weekly_once':
                if ($selectedDaysCount !== 1) {
                    return $this->validationErrorResponse([
                        'delivery_days' => ['Please select exactly 1 day for weekly once delivery']
                    ], 'Weekly once delivery requires exactly 1 day selection');
                }
                break;

            case 'weekly_twice':
                if ($selectedDaysCount !== 2) {
                    return $this->validationErrorResponse([
                        'delivery_days' => ['Please select exactly 2 days for weekly twice delivery']
                    ], 'Weekly twice delivery requires exactly 2 day selections');
                }
                break;

            case 'weekly_thrice':
                if ($selectedDaysCount !== 3) {
                    return $this->validationErrorResponse([
                        'delivery_days' => ['Please select exactly 3 days for weekly thrice delivery']
                    ], 'Weekly thrice delivery requires exactly 3 day selections');
                }
                break;

            case 'custom':
                if ($selectedDaysCount === 0) {
                    return $this->validationErrorResponse([
                        'delivery_days' => ['Please select at least 1 day for custom delivery']
                    ], 'Custom delivery requires at least 1 day selection');
                }
                break;
        }

        // Check for duplicate subscription
        $existingSubscription = Subscription::where('customer_id', $request->customer_id)
            ->where('product_variant_id', $request->product_variant_id)
            ->where('delivery_slot', $request->delivery_slot)
            ->where('is_active', true)
            ->first();

        if ($existingSubscription) {
            return $this->validationErrorResponse([
                'subscription' => ['Duplicate subscription not allowed']
            ], 'Customer already has an active subscription for this product in this time slot');
        }

        // Validate delivery_days based on schedule type
        $data = $request->only([
            'customer_id',
            'product_variant_id',
            'package_quantity',
            'billing_type',
            'delivery_schedule_type',
            'interval_days',
            'delivery_slot',
            'price_type',
            'delivery_days',
            'excluded_dates',
            'start_date',
            'end_date',
            'auto_renew',
        ]);
        
        // Auto-set delivery_base_type based on schedule_type
        $data['delivery_base_type'] = match($data['delivery_schedule_type']) {
            'daily', 'alternate', 'interval' => 'date_based',
            'weekly_once', 'weekly_twice', 'weekly_thrice', 'custom' => 'day_based',
            default => 'day_based',
        };

        // Auto-set delivery_days for preset schedules (use full format to match frontend)
        if ($data['delivery_schedule_type'] === 'daily') {
            $data['delivery_days'] = [
                'monday' => true, 'tuesday' => true, 'wednesday' => true, 'thursday' => true,
                'friday' => true, 'saturday' => true, 'sunday' => true
            ];
        } elseif ($data['delivery_schedule_type'] === 'alternate') {
            // For alternate days, we'll use the model's logic, but set all days to false
            $data['delivery_days'] = [
                'monday' => false, 'tuesday' => false, 'wednesday' => false, 'thursday' => false,
                'friday' => false, 'saturday' => false, 'sunday' => false
            ];
        } elseif (in_array($data['delivery_schedule_type'], ['weekly_once', 'weekly_twice', 'weekly_thrice', 'custom'])) {
            // Validate that correct number of days are selected
            $selectedDays = array_filter($data['delivery_days'] ?? []);
            $requiredDays = [
                'weekly_once' => 1,
                'weekly_twice' => 2,
                'weekly_thrice' => 3,
            ];
            
                if (isset($requiredDays[$data['delivery_schedule_type']]) && count($selectedDays) !== $requiredDays[$data['delivery_schedule_type']]) {
                return $this->validationErrorResponse([
                    'delivery_days' => ["Please select exactly {$requiredDays[$data['delivery_schedule_type']]} day(s) for {$data['delivery_schedule_type']} schedule"]
                ]);
            }

            if ($data['delivery_schedule_type'] === 'custom' && count($selectedDays) === 0) {
                return $this->validationErrorResponse([
                    'delivery_days' => ['Please select at least one delivery day for custom schedule']
                ]);
            }
        }

        // Add branch_id and business_id from authenticated user
        $branchId = $this->getBranchId($request);
        $data['business_id'] = $request->user()->business_id;
        $data['branch_id'] = $branchId;
        
        // Wrap in transaction for data consistency
        return DB::transaction(function () use ($data) {
            $subscription = Subscription::create($data);

            // Refresh to get database defaults
            $subscription->refresh();
            
            // Log subscription creation
            $subscription->logCreation();

            return $this->createdResponse(
                new SubscriptionResource($subscription->load(['customer', 'productVariant'])),
                'Subscription created successfully'
            );
        });
    }

    /**
     * Get subscriptions list with portal owner context support
     * 
     * Retrieves paginated subscriptions with three operational modes for portal owners
     * and standard filtering for regular users.
     * 
     * Portal Owner Context Modes:
     * MODE 1 (Portal): No business selected - returns aggregated statistics by business/branch
     * MODE 2 (Business): Business selected - returns branch-level statistics for that business
     * MODE 3 (Branch): Business + branch selected - returns actual subscription list
     * 
     * Authorization:
     * - Uses viewAny policy (SubscriptionPolicy::viewAny)
     * - Portal Owner: Context-aware (3 modes)
     * - Business Owner: All subscriptions in their business
     * - Manager: Subscriptions in their branch
     * - Accountant: Read-only access to their branch
     * - Counter Staff: Read-only access to their branch
     * 
     * Filters:
     * - status: Optional, enum (active, paused)
     *   - active: is_active=true AND is_paused=false
     *   - paused: is_active=true AND is_paused=true
     *   - No filter: Returns all subscriptions
     * - customer_id: Optional, UUID - filter by customer
     * - per_page: Optional, 1-100 (default: 20)
     * 
     * Multi-Tenancy:
     * - Portal Owner: Uses context from middleware (portal_business_context, portal_branch_context)
     * - Business Owner: Filters by business_id via branch relationship
     * - Branch Staff: Automatically filtered by branch_id
     * 
     * Relationships Loaded:
     * - customer: Subscription customer
     * - productVariant: Product being delivered
     * 
     * Current Price Calculation:
     * - Dynamically adds current_price to each subscription
     * - Fetches from product_prices table based on price_type
     * - Used for delivery charge calculation
     * 
     * Response Structure (MODE 3 & Regular Users):
     * {
     *   "data": [{ subscription resources with current_price }],
     *   "current_page": 1,
     *   "per_page": 20,
     *   "total": 150,
     *   "last_page": 8,
     *   "from": 1,
     *   "to": 20
     * }
     * 
     * Response Structure (MODE 1 & MODE 2):
     * {
     *   "mode": "portal_summary",
     *   "data": [{ branch-level aggregates }],
     *   "grand_total": { overall statistics }
     * }
     * 
     * Use Cases:
     * - Subscription management page
     * - Customer subscription history
     * - Active subscriptions dashboard
     * - Paused subscriptions review
     * - Portal-level subscription overview
     * 
     * @param Request $request HTTP request with filters
     * @return \Illuminate\Http\JsonResponse Paginated subscriptions or portal summary
     * @see SubscriptionResource for response structure
     * @see getPortalSummary() for MODE 1 & MODE 2 logic
     */
    public function index(Request $request)
    {
        $user = $request->user();
        
        // Portal owners: Return summary data unless BOTH business AND branch are selected
        if ($user->hasRole('portal_owner')) {
            $businessId = $request->attributes->get('portal_business_context');
            $branchId = $request->attributes->get('portal_branch_context');
            
            // MODE 1: Portal Mode (no business selected) - show all business/branch cards
            if (!$businessId) {
                return $this->getPortalSummary($request);
            }
            
            // MODE 2: Business Mode (business selected, no branch) - show only that business's branch cards
            if ($businessId && !$branchId) {
                return $this->getPortalSummary($request, $businessId);
            }
            
            // MODE 3: Branch Mode (business + branch selected) - continue to show subscription list below
        }
        
        $query = Subscription::query()
            ->with(['customer', 'productVariant']);

        // Apply branch context filtering
        $businessId = $request->attributes->get('portal_business_context');
        $branchId = $request->attributes->get('portal_branch_context');
        
        // MODE 1: Portal Mode - no business selected
        // Already handled above with getPortalSummary()
        
        // MODE 2: Business Mode - business selected, all branches in that business
        if (($user->hasRole('portal_owner') || $user->hasRole('business_owner')) && $businessId && !$branchId) {
            $query->whereHas('branch', function ($q) use ($businessId) {
                $q->where('business_id', $businessId);
            });
        }
        // MODE 3: Branch Mode or regular staff - specific branch
        else {
            $branchIdToUse = $this->getBranchId($request);
            $query->where('branch_id', $branchIdToUse);
        }

        // Filter by status if requested
        if ($request->has('status')) {
            $status = $request->status;
            if ($status === 'active') {
                $query->where('is_active', true)->where('is_paused', false);
            } elseif ($status === 'paused') {
                $query->where('is_active', true)->where('is_paused', true);
            }
        }
        // No default filter - return all subscriptions

        if ($request->has('customer_id')) {
            $query->where('customer_id', $request->customer_id);
        }

        $perPage = $request->get('per_page', 20);
        $subscriptions = $query->paginate($perPage);

        // Add current prices to each subscription
        $subscriptions->getCollection()->transform(function ($subscription) {
            $subscription->current_price = $this->getCurrentPrice($subscription);
            return $subscription;
        });

        // Get pagination data
        $paginationData = [
            'data' => SubscriptionResource::collection($subscriptions->items()),
            'current_page' => $subscriptions->currentPage(),
            'per_page' => $subscriptions->perPage(),
            'total' => $subscriptions->total(),
            'last_page' => $subscriptions->lastPage(),
            'from' => $subscriptions->firstItem(),
            'to' => $subscriptions->lastItem(),
        ];

        return $this->successResponse($paginationData, 'Subscriptions retrieved successfully');
    }
    
    /**
     * Get portal-level summary of subscriptions across all businesses or specific business
     * This shows aggregated data without exposing individual customer details
     * 
     * @param Request $request
     * @param string|null $businessId Optional business ID to filter branches
     */
    private function getPortalSummary(Request $request, ?string $businessId = null)
    {
        // Start with branches and left join subscriptions to get all branches, even those without subscriptions
        $query = \DB::table('branches as b')
            ->join('businesses as bus', 'b.business_id', '=', 'bus.id')
            ->leftJoin('subscriptions as s', 'b.id', '=', 's.branch_id')
            ->select([
                'bus.id as business_id',
                'bus.business_name',
                'bus.business_code',
                'b.id as branch_id',
                'b.name as branch_name',
                'b.code as branch_code',
                \DB::raw('COUNT(s.id) as total_subscriptions'),
                \DB::raw('SUM(CASE WHEN s.is_active = true AND s.is_paused = false THEN 1 ELSE 0 END) as active_subscriptions'),
                \DB::raw('SUM(CASE WHEN s.is_paused = true THEN 1 ELSE 0 END) as paused_subscriptions'),
                \DB::raw('SUM(CASE WHEN s.is_active = false OR s.end_date < CURRENT_DATE THEN 1 ELSE 0 END) as expired_subscriptions'),
                \DB::raw('SUM(CASE WHEN s.delivery_slot = \'morning\' THEN 1 ELSE 0 END) as morning_subscriptions'),
                \DB::raw('SUM(CASE WHEN s.delivery_slot = \'evening\' THEN 1 ELSE 0 END) as evening_subscriptions'),
                \DB::raw('SUM(CASE WHEN s.billing_type = \'prepaid\' THEN 1 ELSE 0 END) as prepaid_subscriptions'),
                \DB::raw('SUM(CASE WHEN s.billing_type = \'postpaid\' THEN 1 ELSE 0 END) as postpaid_subscriptions'),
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
                'total_subscriptions' => $summary->sum('total_subscriptions'),
                'active' => $summary->sum('active_subscriptions'),
                'paused' => $summary->sum('paused_subscriptions'),
                'expired' => $summary->sum('expired_subscriptions'),
                'morning' => $summary->sum('morning_subscriptions'),
                'evening' => $summary->sum('evening_subscriptions'),
                'prepaid' => $summary->sum('prepaid_subscriptions'),
                'postpaid' => $summary->sum('postpaid_subscriptions'),
            ]
        ], 'Portal-level subscription summary');
    }

    /**
     * Get expired subscriptions
     */
    public function expired(Request $request)
    {
        $user = $request->user();
        
        // Portal owners MUST have business context to view subscriptions
        if ($user->hasRole('portal_owner')) {
            $businessId = $request->attributes->get('portal_business_context');
            
            if (!$businessId) {
                return $this->errorResponse(
                    'Please select a business to view expired subscriptions',
                    400,
                    ['error_code' => 'BUSINESS_CONTEXT_REQUIRED']
                );
            }
        }
        
        $query = Subscription::query()
            ->with(['customer', 'productVariant'])
            ->where('end_date', '<', now()->toDateString());

        // Apply branch context filtering
        $businessId = $request->attributes->get('portal_business_context');
        $branchId = $request->attributes->get('portal_branch_context');
        
        // MODE 2: Business Mode - business selected, all branches in that business
        if (($user->hasRole('portal_owner') || $user->hasRole('business_owner')) && $businessId && !$branchId) {
            $query->whereHas('branch', function ($q) use ($businessId) {
                $q->where('business_id', $businessId);
            });
        }
        // MODE 3: Branch Mode or regular staff - specific branch
        else {
            $branchIdToUse = $this->getBranchId($request);
            $query->where('branch_id', $branchIdToUse);
        }

        if ($request->has('customer_id')) {
            $query->where('customer_id', $request->customer_id);
        }

        $perPage = $request->get('per_page', 20);
$subscriptions = $query->paginate($perPage);

        // Add current prices to each subscription
        $subscriptions->getCollection()->transform(function ($subscription) {
            $subscription->current_price = $this->getCurrentPrice($subscription);
            $subscription->status = 'expired';
            return $subscription;
        });

        return $this->successResponse(
            SubscriptionResource::collection($subscriptions)->response()->getData(true),
            'Expired subscriptions retrieved successfully'
        );
    }

    /**
     * Get single subscription
     */
    public function show(Request $request, Subscription $subscription)
    {
        $user = $request->user();
        $branchId = $this->getBranchId($request);
        
        // Check business access first
        if ($subscription->customer->business_id !== $user->business_id && !$user->hasRole('portal_owner')) {
            return $this->forbiddenResponse('Unauthorized access to subscription from different business');
        }
        
        // If specific branch context, verify resource belongs to that branch
        if ($branchId && $subscription->customer->branch_id !== $branchId) {
            return $this->forbiddenResponse('Unauthorized access to subscription from different branch');
        }

        return $this->successResponse(
            new SubscriptionResource($subscription->load(['customer', 'productVariant'])),
            'Subscription retrieved successfully'
        );
    }

    /**
     * Update subscription
     */
    public function update(Request $request, Subscription $subscription)
    {
        $user = $request->user();
        $branchId = $this->getBranchId($request);
        
        // Check business access first
        if ($subscription->customer->business_id !== $user->business_id && !$user->hasRole('portal_owner')) {
            return $this->forbiddenResponse('Unauthorized access to subscription from different business');
        }
        
        // If specific branch context, verify resource belongs to that branch
        if ($branchId && $subscription->customer->branch_id !== $branchId) {
            return $this->forbiddenResponse('Unauthorized access to subscription from different branch');
        }

        $validator = Validator::make($request->all(), [
            'package_quantity' => 'integer|min:1',
            'billing_type' => Rule::in(['prepaid', 'pay_per_parcel', 'postpaid', 'monthly']),
            'delivery_schedule_type' => Rule::in(['daily', 'alternate', 'interval', 'weekly_once', 'weekly_twice', 'weekly_thrice', 'custom']),
            'interval_days' => ['nullable', 'required_if:delivery_schedule_type,interval', 'integer', 'min:3', 'max:7'],
            'delivery_slot' => Rule::in(['morning', 'evening']),
            'price_type' => Rule::in(['retail', 'wholesale']),
            'delivery_days' => 'array',
            'delivery_days.monday' => 'sometimes|boolean',
            'delivery_days.tuesday' => 'sometimes|boolean',
            'delivery_days.wednesday' => 'sometimes|boolean',
            'delivery_days.thursday' => 'sometimes|boolean',
            'delivery_days.friday' => 'sometimes|boolean',
            'delivery_days.saturday' => 'sometimes|boolean',
            'delivery_days.sunday' => 'sometimes|boolean',
            'excluded_dates' => 'array',
            'excluded_dates.*' => 'date',
            'start_date' => 'date',  // Allow past dates for existing subscriptions
            'end_date' => 'nullable|date|after:start_date',
            'auto_renew' => 'boolean',
            'is_active' => 'boolean',
        ]);

        if ($validator->fails()) {
            return $this->validationErrorResponse($validator->errors()->toArray());
        }

        // Custom validation for delivery days based on schedule type (if being updated)
        if ($request->has('delivery_schedule_type') && $request->has('delivery_days')) {
            $deliveryDays = $request->delivery_days ?? [];
            $scheduleType = $request->delivery_schedule_type;
            $selectedDaysCount = count(array_filter($deliveryDays));

            switch ($scheduleType) {
                case 'interval':
                case 'alternate':
                    // Interval and alternate schedules are DATE-BASED (calculated from start_date)
                    // They don't use delivery_days selection - deliveries happen every N days from start
                    break;

                case 'weekly_once':
                    if ($selectedDaysCount !== 1) {
                        return $this->validationErrorResponse([
                            'delivery_days' => ['Please select exactly 1 day for weekly once delivery']
                        ], 'Weekly once delivery requires exactly 1 day selection');
                    }
                    break;

                case 'weekly_twice':
                    if ($selectedDaysCount !== 2) {
                        return $this->validationErrorResponse([
                            'delivery_days' => ['Please select exactly 2 days for weekly twice delivery']
                        ], 'Weekly twice delivery requires exactly 2 day selections');
                    }
                    break;

                case 'weekly_thrice':
                    if ($selectedDaysCount !== 3) {
                        return $this->validationErrorResponse([
                            'delivery_days' => ['Please select exactly 3 days for weekly thrice delivery']
                        ], 'Weekly thrice delivery requires exactly 3 day selections');
                    }
                    break;

                case 'custom':
                    if ($selectedDaysCount === 0) {
                        return $this->validationErrorResponse([
                            'delivery_days' => ['Please select at least 1 day for custom delivery']
                        ], 'Custom delivery requires at least 1 day selection');
                    }
                    break;
            }
        }

        $data = $request->only([
            'package_quantity',
            'billing_type',
            'delivery_schedule_type',
            'interval_days',
            'delivery_slot',
            'price_type',
            'delivery_days',
            'excluded_dates',
            'start_date',
            'end_date',
            'auto_renew',
            'is_active',
        ]);

        // Auto-set delivery_base_type if schedule type is being updated
        if (isset($data['delivery_schedule_type'])) {
            $data['delivery_base_type'] = match($data['delivery_schedule_type']) {
                'daily', 'alternate', 'interval' => 'date_based',
                'weekly_once', 'weekly_twice', 'weekly_thrice', 'custom' => 'day_based',
                default => 'day_based',
            };
        }

        // Auto-set delivery_days for preset schedules if schedule type is being updated (use full format)
        if (isset($data['delivery_schedule_type'])) {
            if ($data['delivery_schedule_type'] === 'daily') {
                $data['delivery_days'] = [
                    'monday' => true, 'tuesday' => true, 'wednesday' => true, 'thursday' => true,
                    'friday' => true, 'saturday' => true, 'sunday' => true
                ];
            } elseif ($data['delivery_schedule_type'] === 'alternate') {
                $data['delivery_days'] = [
                    'monday' => false, 'tuesday' => false, 'wednesday' => false, 'thursday' => false,
                    'friday' => false, 'saturday' => false, 'sunday' => false
                ];
            }
        }

        // Store original data for logging
        $originalData = $subscription->toArray();
        
        $subscription->update($data);
        
        // Calculate changes for logging
        $changes = [];
        foreach ($data as $key => $value) {
            if (isset($originalData[$key]) && $originalData[$key] != $value) {
                $changes[$key] = [
                    'old' => $originalData[$key],
                    'new' => $value
                ];
            }
        }
        
        // Log the update if there were changes
        if (!empty($changes)) {
            $subscription->logUpdate($originalData, $changes);
        }

        return $this->successResponse(
            new SubscriptionResource($subscription->load(['customer', 'productVariant'])),
            'Subscription updated successfully'
        );
    }

    /**
     * Pause subscription
     */
    public function pause(Request $request, Subscription $subscription)
    {
        $user = $request->user();
        $branchId = $this->getBranchId($request);
        
        // Check business access first
        if ($subscription->customer->business_id !== $user->business_id && !$user->hasRole('portal_owner')) {
            return $this->forbiddenResponse('Unauthorized access to subscription from different business');
        }
        
        // If specific branch context, verify resource belongs to that branch
        if ($branchId && $subscription->customer->branch_id !== $branchId) {
            return $this->forbiddenResponse('Unauthorized access to subscription from different branch');
        }

        // Check if customer is active
        if (!$subscription->customer->is_active) {
            return $this->errorResponse(
                'Cannot pause subscription. Customer is deactivated. Please reactivate the customer first.',
                400,
                ['code' => 'CUSTOMER_INACTIVE', 'details' => [
                    'customer_name' => $subscription->customer->name,
                    'customer_id' => $subscription->customer->id
                ]]
            );
        }

        $validator = Validator::make($request->all(), [
            'pause_start_date' => 'required|date|after_or_equal:today',
            'pause_end_date' => 'nullable|date|after:pause_start_date',
        ], [
            'pause_start_date.after_or_equal' => 'The pause start date must be today or a future date.',
            'pause_end_date.after' => 'The pause end date must be after the pause start date.',
        ]);

        if ($validator->fails()) {
            return $this->validationErrorResponse($validator->errors()->toArray());
        }

        // TRANSACTION: Ensure pause operation and audit log are atomic
        // If logging fails, the pause is rolled back to maintain audit trail integrity
        DB::transaction(function () use ($subscription, $request) {
            $subscription->update([
                'is_paused' => true,
                'pause_start_date' => $request->pause_start_date,
                'pause_end_date' => $request->pause_end_date,
            ]);
            
            // Log the pause action
            $subscription->logPause(
                $request->pause_start_date, 
                $request->pause_end_date, 
                $request->reason
            );
        });

        return $this->successResponse(null, 'Subscription paused successfully');
    }

    /**
     * Resume subscription
     */
    public function resume(Request $request, Subscription $subscription)
    {
        $user = $request->user();
        $branchId = $this->getBranchId($request);
        
        // Check business access first
        if ($subscription->customer->business_id !== $user->business_id && !$user->hasRole('portal_owner')) {
            return $this->forbiddenResponse('Unauthorized access to subscription from different business');
        }
        
        // If specific branch context, verify resource belongs to that branch
        if ($branchId && $subscription->customer->branch_id !== $branchId) {
            return $this->forbiddenResponse('Unauthorized access to subscription from different branch');
        }

        // Check if customer is active
        if (!$subscription->customer->is_active) {
            return $this->errorResponse(
                'Cannot resume subscription. Customer is deactivated. Please reactivate the customer first.',
                400,
                ['code' => 'CUSTOMER_INACTIVE', 'details' => [
                    'customer_name' => $subscription->customer->name,
                    'customer_id' => $subscription->customer->id
                ]]
            );
        }

        // TRANSACTION: Ensure resume operation and audit log are atomic
        // If logging fails, the resume is rolled back to maintain audit trail integrity
        DB::transaction(function () use ($subscription) {
            $subscription->update([
                'is_paused' => false,
                'pause_start_date' => null,
                'pause_end_date' => null,
            ]);
            
            // Log the resume action
            $subscription->logResume();
        });

        return $this->successResponse(null, 'Subscription resumed successfully');
    }

    /**
     * Delete subscription (soft delete)
     */
    public function destroy(Request $request, Subscription $subscription)
    {
        $user = $request->user();
        $branchId = $this->getBranchId($request);
        
        // Check business access first
        if ($subscription->customer->business_id !== $user->business_id && !$user->hasRole('portal_owner')) {
            return $this->forbiddenResponse('Unauthorized access to subscription from different business');
        }
        
        // If specific branch context, verify resource belongs to that branch
        if ($branchId && $subscription->customer->branch_id !== $branchId) {
            return $this->forbiddenResponse('Unauthorized access to subscription from different branch');
        }

        // TRANSACTION: Ensure cancellation and audit log are atomic
        // If logging fails, the cancellation is rolled back to maintain audit trail integrity
        DB::transaction(function () use ($subscription) {
            $subscription->update([
                'is_active' => false,
                'end_date' => now()->toDateString(),
            ]);
            
            // Log the cancellation
            $subscription->logCancellation();
        });

        return $this->successResponse(null, 'Subscription cancelled successfully');
    }

    /**
     * Cancel subscription
     */
    public function cancel(Request $request, Subscription $subscription)
    {
        $user = $request->user();
        $branchId = $this->getBranchId($request);
        
        // Check business access first
        if ($subscription->customer->business_id !== $user->business_id && !$user->hasRole('portal_owner')) {
            return $this->forbiddenResponse('Unauthorized access to subscription from different business');
        }
        
        // If specific branch context, verify resource belongs to that branch
        if ($branchId && $subscription->customer->branch_id !== $branchId) {
            return $this->forbiddenResponse('Unauthorized access to subscription from different branch');
        }

        // TRANSACTION: Ensure cancellation and audit log are atomic
        // If logging fails, the cancellation is rolled back to maintain audit trail integrity
        DB::transaction(function () use ($subscription) {
            $subscription->update([
                'is_active' => false,
                'end_date' => now()->toDateString(),
            ]);
            
            // Log the cancellation
            $subscription->logCancellation();
        });

        return $this->successResponse(null, 'Subscription cancelled successfully');
    }

    /**
     * Get all subscriptions without pagination (for dashboard counts)
     */
    public function all(Request $request)
    {
        $user = $request->user();
        
        $query = Subscription::query()
            ->with(['customer', 'productVariant']);
        
        // Apply branch context filtering
        $businessId = $request->attributes->get('portal_business_context');
        $branchId = $request->attributes->get('portal_branch_context');
        
        // MODE 1: Portal Mode - no business selected - return all
        if ($user->hasRole('portal_owner') && !$businessId) {
            // No filter - show all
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
        
        $subscriptions = $query->get();
        
        // Add current prices to each subscription
        $subscriptions->transform(function ($subscription) {
            $subscription->current_price = $this->getCurrentPrice($subscription);
            return $subscription;
        });
        
        return $this->successResponse(
            SubscriptionResource::collection($subscriptions),
            'All subscriptions retrieved successfully'
        );
    }

    /**
     * Get subscription analytics
     */
    public function analytics(Request $request)
    {
        try {
            $user = $request->user();
            
            // Get all subscriptions for the current branch context
            $branchId = $this->getBranchId($request);
            $subscriptions = Subscription::query()
                ->whereHas('customer', function ($q) use ($branchId) {
                    $q->where('branch_id', $branchId);
                })
                ->with(['customer', 'productVariant'])
                ->get();

            // Calculate basic metrics
            $totalActive = $subscriptions->where('is_active', true)->where('is_paused', false)->count();
            $totalPaused = $subscriptions->where('is_active', true)->where('is_paused', true)->count();
            $totalCancelled = $subscriptions->where('is_active', false)->count();

            // Calculate revenue projections
            $totalRevenueProjection = 0;
            $monthlyRevenueProjection = 0;
            $customerBreakdown = [
                'retail_customers' => 0,
                'wholesale_customers' => 0,
                'retail_revenue' => 0,
                'wholesale_revenue' => 0
            ];

            $deliveryScheduleBreakdown = [
                'daily' => 0,
                'alternate' => 0,
                'weekly_once' => 0,
                'weekly_twice' => 0,
                'weekly_thrice' => 0,
                'custom' => 0
            ];

            $productRevenue = [];

            foreach ($subscriptions->where('is_active', true) as $subscription) {
                // Calculate monthly revenue for this subscription
                $monthlyDeliveries = $this->calculateMonthlyDeliveries($subscription);
                
                // Get current price directly from ProductPrice model
                $unitPrice = 50; // Default price for analytics
                try {
                    $priceRecord = \App\Models\ProductPrice::query()
                        ->where('product_variant_id', $subscription->product_variant_id)
                        ->where('price_type', $subscription->price_type ?? 'retail')
                        ->where('status', 'Active')
                        ->orderBy('effective_from', 'desc')
                        ->first();
                    
                    $unitPrice = $priceRecord ? $priceRecord->price : 50;
                } catch (\Exception $e) {
                    // Use default price
                    $unitPrice = 50;
                }
                
                $monthlyRevenue = $monthlyDeliveries * $unitPrice * $subscription->package_quantity;
                
                $totalRevenueProjection += $monthlyRevenue * 12; // Annual projection
                $monthlyRevenueProjection += $monthlyRevenue;

                // Customer breakdown
                if ($subscription->customer && $subscription->customer->customer_type === 'retail') {
                    $customerBreakdown['retail_customers']++;
                    $customerBreakdown['retail_revenue'] += $monthlyRevenue;
                } else {
                    $customerBreakdown['wholesale_customers']++;
                    $customerBreakdown['wholesale_revenue'] += $monthlyRevenue;
                }

                // Delivery schedule breakdown
                $scheduleType = $subscription->delivery_schedule_type;
                if (isset($deliveryScheduleBreakdown[$scheduleType])) {
                    $deliveryScheduleBreakdown[$scheduleType]++;
                }

                // Product revenue tracking
                if ($subscription->productVariant) {
                    $productName = $subscription->productVariant->name;
                    if (!isset($productRevenue[$productName])) {
                        $productRevenue[$productName] = [
                            'product_name' => $productName,
                            'subscription_count' => 0,
                            'revenue_projection' => 0
                        ];
                    }
                    $productRevenue[$productName]['subscription_count']++;
                    $productRevenue[$productName]['revenue_projection'] += $monthlyRevenue;
                }
            }

            // Sort products by subscription count
            $popularProducts = collect($productRevenue)
                ->sortByDesc('subscription_count')
                ->values()
                ->toArray();

            // Generate subscription trends (last 6 months)
            $subscriptionTrends = $this->generateSubscriptionTrends($user->branch_id);

            return $this->successResponse([
                'total_active_subscriptions' => $totalActive,
                'total_paused_subscriptions' => $totalPaused,
                'total_cancelled_subscriptions' => $totalCancelled,
                'total_revenue_projection' => $totalRevenueProjection,
                'monthly_revenue_projection' => $monthlyRevenueProjection,
                'popular_products' => array_slice($popularProducts, 0, 10),
                'subscription_trends' => $subscriptionTrends,
                'customer_breakdown' => $customerBreakdown,
                'delivery_schedule_breakdown' => $deliveryScheduleBreakdown
            ], 'Analytics retrieved successfully');
        } catch (\Exception $e) {
            return $this->serverErrorResponse('Error loading analytics: ' . $e->getMessage());
        }
    }

    /**
     * Calculate monthly deliveries for a subscription
     */
    private function calculateMonthlyDeliveries(Subscription $subscription): int
    {
        $deliveryDays = $subscription->delivery_days ?? [];
        $selectedDays = array_filter($deliveryDays, fn($selected) => $selected);
        
        switch ($subscription->delivery_schedule_type) {
            case 'daily':
                return 30; // Approximate monthly deliveries
            case 'alternate':
                return 15; // Every other day
            case 'weekly_once':
                return 4; // Once per week
            case 'weekly_twice':
                return 8; // Twice per week
            case 'weekly_thrice':
                return 12; // Three times per week
            case 'custom':
            default:
                return count($selectedDays) * 4; // Approximate monthly based on selected days
        }
    }

    /**
     * Generate subscription trends for the last 6 months
     */
    private function generateSubscriptionTrends(string $branchId): array
    {
        $trends = [];
        $months = [];
        
        for ($i = 5; $i >= 0; $i--) {
            $date = now()->subMonths($i);
            $months[] = $date->format('M Y');
            
            // Get subscriptions created in this month
            $monthStart = $date->startOfMonth();
            $monthEnd = $date->endOfMonth();
            
            $activeCount = Subscription::query()
                ->whereHas('customer', function ($q) use ($branchId) {
                    $q->where('branch_id', $branchId);
                })
                ->where('is_active', true)
                ->whereBetween('created_at', [$monthStart, $monthEnd])
                ->count();
            
            // Calculate revenue for this month (simplified)
            $revenue = $activeCount * 1000; // Simplified calculation
            
            $trends[] = [
                'month' => $date->format('M Y'),
                'active_count' => $activeCount,
                'revenue' => $revenue
            ];
        }
        
        return $trends;
    }

    /**
     * Get current price for a subscription
     */
    private function getCurrentPrice(Subscription $subscription): ?float
    {
        try {
            $priceRecord = ProductPrice::query()
                ->where('product_variant_id', $subscription->product_variant_id)
                ->where('price_type', $subscription->price_type ?? 'retail')
                ->where('status', 'Active')
                ->orderBy('effective_from', 'desc')
                ->first();
            
            return $priceRecord ? $priceRecord->price : null;
        } catch (\Exception $e) {
            return null;
        }
    }

    /**
     * Get subscription activity logs/history
     * 
     * Returns all audit logs for a subscription including creation, updates,
     * pauses, resumes, and cancellations.
     * 
     * Authorization:
     * - Portal Owner: Can view logs for any subscription
     * - Business Owner: Can view logs for subscriptions in their business
     * - Manager/Staff: Can view logs for subscriptions in their branch
     * 
     * @param Request $request
     * @param Subscription $subscription
     * @return \Illuminate\Http\JsonResponse
     */
    public function logs(Request $request, Subscription $subscription)
    {
        $user = $request->user();
        $branchId = $this->getBranchId($request);
        
        // Check business access first
        if ($subscription->business_id !== $user->business_id && !$user->hasRole('portal_owner')) {
            return $this->forbiddenResponse('Unauthorized access to subscription from different business');
        }
        
        // If specific branch context, verify resource belongs to that branch
        if ($branchId && $subscription->branch_id !== $branchId) {
            return $this->forbiddenResponse('Unauthorized access to subscription from different branch');
        }

        // Get logs with user relationship, ordered by most recent first
        $logs = $subscription->logs()
            ->with('user:id,name,email')
            ->orderBy('created_at', 'desc')
            ->get();

        return $this->successResponse($logs, 'Subscription logs retrieved successfully');
    }
}
