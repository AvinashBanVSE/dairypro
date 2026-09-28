<?php

namespace App\Http\Controllers\Api;

use App\Enums\DeliverySlot;
use App\Enums\DeliveryStatus;
use App\Http\Controllers\Controller;
use App\Http\Traits\ApiResponse;
use App\Http\Resources\DeliveryResource;
use App\Models\Delivery;
use App\Services\Delivery\AutoAssignmentService;
use App\Services\Inventory\StockMovementService;
use App\Services\Accounting\LedgerService;
use App\Services\Delivery\DeliveryGeneratorService;
use App\Traits\ValidateBranchContext;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Spatie\LaravelPdf\Facades\Pdf;

/**
 * DeliveryController - Manages daily delivery operations and lifecycle
 * 
 * Handles the complete delivery workflow from generation to completion with integrated
 * inventory tracking and financial ledger updates.
 * 
 * Key Services:
 * - DeliveryGeneratorService: Auto-generates deliveries from subscriptions
 * - AutoAssignmentService: Assigns deliveries to delivery staff
 * - StockMovementService: Tracks inventory reduction on delivery
 * - LedgerService: Updates customer ledger on delivery completion
 * 
 * Authorization: Branch-scoped, delivery staff see only assigned deliveries.
 * Multi-Tenancy: business_id and branch_id enforced, portal owner context supported.
 * 
 * @package App\Http\Controllers\Api
 * @see App\Models\Delivery
 * @see App\Policies\DeliveryPolicy
 */
class DeliveryController extends Controller
{
    use ApiResponse, ValidateBranchContext;
    public function __construct(
        private AutoAssignmentService $assignmentService,
        private StockMovementService $stockService,
        private LedgerService $ledgerService,
        private DeliveryGeneratorService $generator
    ) {}

    /**
     * Display a listing of deliveries with filters
     * 
     * Retrieves paginated list of deliveries with comprehensive filtering capabilities.
     * Defaults to today's deliveries if no date specified.
     * 
     * Authorization:
     * - Portal Owner: Can view all deliveries (context-dependent)
     * - Business Owner: Can view all deliveries in their business
     * - Manager: Can view deliveries from their branch
     * - Delivery Staff: Can view deliveries assigned to them
     * - Accountant: Can view deliveries from their branch (for billing)
     * 
     * Validation:
     * - date: Optional, valid date (defaults to today)
     * - status: Optional, enum (pending, assigned, out_for_delivery, delivered, failed, cancelled)
     * - assigned_to: Optional, UUID of delivery staff
     * - customer_id: Optional, UUID to filter by customer
     * - delivery_slot: Optional, enum (morning, evening)
     * - per_page: Optional, 1-100 (default: 20)
     * - branch_id: Optional, UUID for owners with multi-branch access
     * 
     * Multi-Tenancy:
     * - Portal/Business owners: Use portal_branch_context or branch_id parameter
     * - Regular staff: Automatically filtered by user.branch_id
     * - Ensures branch isolation
     * 
     * Relationships Loaded:
     * - customer: Delivery customer details
     * - productVariant: Product being delivered
     * - assignedTo: Delivery staff member
     * - subscription: Source subscription (if from subscription)
     * 
     * Default Behavior:
     * - Shows today's deliveries if no date filter provided
     * - Prevents accidental loading of all historical deliveries
     * 
     * Sorting:
     * - Primary: delivery_date DESC (most recent first)
     * - Secondary: delivery_slot (morning before evening)
     * 
     * Use Cases:
     * - Daily delivery dispatch board
     * - Delivery staff assignment interface
     * - Customer delivery history
     * - Delivery performance tracking
     * - Route planning
     * 
     * @param Request $request HTTP request with filters
     * @return JsonResponse Paginated delivery list
     * @see DeliveryResource for response structure
     */
    public function index(Request $request): JsonResponse
    {
        $request->validate([
            'date' => 'sometimes|date',
            'status' => ['sometimes', DeliveryStatus::validationRule()],
            'assigned_to' => 'sometimes|uuid',
            'customer_id' => 'sometimes|uuid',
            'delivery_slot' => ['sometimes', DeliverySlot::validationRule()],
            'per_page' => 'sometimes|integer|min:1|max:100',
            'branch_id' => 'sometimes|uuid',
        ]);

        // Authorize access to delivery listing (denies counter_staff per policy)
        $this->authorize('viewAny', Delivery::class);

        $user = $request->user();
        $businessId = $request->attributes->get('portal_business_context');
        $branchId = $request->attributes->get('portal_branch_context');
        
        // MODE 1: Portal Mode (portal owner, no business selected)
        if ($user->hasRole('portal_owner') && !$businessId) {
            return $this->getPortalDeliverySummary($request);
        }
        
        // MODE 2: Business Mode (portal/business owner, business selected, no branch)
        if (($user->hasRole('portal_owner') || $user->hasRole('business_owner')) 
            && $businessId && !$branchId) {
            return $this->getPortalDeliverySummary($request, $businessId);
        }
        
        // MODE 3: Branch Mode - normal query
        $query = Delivery::query()
            ->with(['customer', 'productVariant', 'assignedTo', 'subscription']);

        // Apply branch context filtering
        $businessId = $request->attributes->get('portal_business_context');
        $branchId = $request->attributes->get('portal_branch_context') ?? $request->input('branch_id');
        
        // MODE 1: Portal Owner, no business selected - show all deliveries
        if ($user->hasRole('portal_owner') && !$businessId) {
            // No filter - show all deliveries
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

        // Delivery staff must only see their own assigned deliveries (Q4/Q23)
        if ($user->hasRole('delivery_staff') && !$user->hasAnyRole(['business_owner','manager'])) {
            $query->where('assigned_to', $user->id);
        }

        // Apply filters
        if ($request->has('date')) {
            $query->whereDate('delivery_date', $request->date);
        }

        if ($request->has('status')) {
            $query->where('status', $request->status);
        }

        if ($request->has('assigned_to')) {
            $query->where('assigned_to', $request->assigned_to);
        }

        if ($request->has('customer_id')) {
            $query->where('customer_id', $request->customer_id);
        }

        if ($request->has('delivery_slot')) {
            $query->where('delivery_slot', $request->delivery_slot);
        }

        // Default to today's deliveries if no date filter
        if (!$request->has('date')) {
            $query->whereDate('delivery_date', now()->toDateString());
        }

        $deliveries = $query->orderBy('delivery_date', 'desc')
                          ->orderBy('delivery_slot')
                          ->paginate($request->get('per_page', 20));

        return $this->successResponse(
            DeliveryResource::collection($deliveries)->response()->getData(true),
            'Deliveries retrieved successfully'
        );
    }

    /**
     * Get portal-level delivery summary
     * 
     * Returns aggregated delivery data grouped by business and branch.
     * Includes status breakdown and today's deliveries count.
     * 
     * @param Request $request
     * @param string|null $businessId Optional business UUID filter
     * @return JsonResponse
     */
    private function getPortalDeliverySummary(Request $request, ?string $businessId = null)
    {
        try {
            $query = \DB::table('branches as b')
                ->join('businesses as bus', 'b.business_id', '=', 'bus.id')
                ->leftJoin('deliveries as d', function($join) {
                    $join->on('b.id', '=', 'd.branch_id');
                })
                ->select([
                    'bus.id as business_id',
                    'bus.business_name',
                    'bus.business_code',
                    'b.id as branch_id',
                    'b.name as branch_name',
                    'b.code as branch_code',
                    \DB::raw('COUNT(d.id) as total_deliveries'),
                    \DB::raw('COALESCE(SUM(CASE WHEN d.status = \'pending\' THEN 1 ELSE 0 END), 0) as pending'),
                    \DB::raw('COALESCE(SUM(CASE WHEN d.status = \'assigned\' THEN 1 ELSE 0 END), 0) as assigned'),
                    \DB::raw('COALESCE(SUM(CASE WHEN d.status = \'in_transit\' THEN 1 ELSE 0 END), 0) as in_transit'),
                    \DB::raw('COALESCE(SUM(CASE WHEN d.status = \'delivered\' THEN 1 ELSE 0 END), 0) as delivered'),
                    \DB::raw('COALESCE(SUM(CASE WHEN d.status = \'failed\' THEN 1 ELSE 0 END), 0) as failed'),
                    \DB::raw('COALESCE(SUM(CASE WHEN d.status = \'cancelled\' THEN 1 ELSE 0 END), 0) as cancelled'),
                    \DB::raw('COALESCE(SUM(CASE WHEN d.delivery_date = CURRENT_DATE THEN 1 ELSE 0 END), 0) as today_deliveries'),
                ])
                ->whereNull('b.deleted_at')
                ->where('bus.is_active', true);
            
            // Filter by business if provided
            if ($businessId) {
                $query->where('bus.id', $businessId);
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
                    'total_deliveries' => (int) $summary->sum('total_deliveries'),
                    'pending' => (int) $summary->sum('pending'),
                    'assigned' => (int) $summary->sum('assigned'),
                    'in_transit' => (int) $summary->sum('in_transit'),
                    'delivered' => (int) $summary->sum('delivered'),
                    'failed' => (int) $summary->sum('failed'),
                    'cancelled' => (int) $summary->sum('cancelled'),
                    'today' => (int) $summary->sum('today_deliveries'),
                ]
            ], 'Portal-level delivery summary');
        } catch (\Exception $e) {
            \Log::error('Delivery portal summary error: ' . $e->getMessage());
            
            return $this->errorResponse(
                'Failed to generate delivery summary',
                500,
                ['error' => $e->getMessage()]
            );
        }
    }

    /**
     * Store a newly created delivery (manual delivery creation)
     * 
     * Creates ad-hoc delivery outside of subscription automation.
     * Useful for one-time orders or walk-in customers.
     * 
     * Authorization:
     * - Uses create policy (DeliveryPolicy::create)
     * - Portal Owner: Can create for any branch
     * - Business Owner: Can create for any branch in their business
     * - Manager: Can create for their branch customers
     * - Counter Staff: Can create for their branch
     * 
     * Validation:
     * - customer_id: Required, UUID, must exist
     * - product_variant_id: Required, UUID, product to deliver
     * - subscription_id: Optional, UUID (if related to subscription)
     * - quantity: Required, numeric, min 0.001 (supports decimal quantities)
     * - unit_price: Required, numeric, min 0.01
     * - discount_amount: Optional, numeric, 0 to 999999.99
     * - delivery_date: Required, date, must be >= today
     * - delivery_slot: Required, enum (morning, evening)
     * - delivery_note: Optional, string, max 500 characters
     * 
     * Delivery Group Logic:
     * - Groups multiple items for same customer/date/slot
     * - If existing delivery for same customer+date+slot exists, reuses delivery_group_id
     * - Otherwise generates new UUID for delivery_group_id
     * - Enables batching deliveries for efficient routing
     * 
     * Amount Calculation:
     * - subtotal = quantity × unit_price
     * - total_amount = subtotal - discount_amount
     * - Ensures total doesn't go negative (max(0, subtotal - discount))
     * 
     * Auto-Set Fields:
     * - business_id: From authenticated user
     * - branch_id: From authenticated user
     * - status: PENDING (default initial status)
     * - delivery_group_id: Generated or reused
     * 
     * Multi-Tenancy:
     * - Cannot create delivery for customer in different branch
     * - business_id and branch_id enforced
     * 
     * Use Cases:
     * - Walk-in customer purchase
     * - One-time delivery order
     * - Manual delivery creation by counter staff
     * -補delivery for failed/missed subscription delivery
     * - Special order outside subscription
     * 
     * @param Request $request HTTP request with delivery details
     * @return JsonResponse Created delivery resource (201)
     * @throws \Illuminate\Validation\ValidationException if validation fails
     * @throws \Illuminate\Auth\Access\AuthorizationException if unauthorized
     * @see DeliveryPolicy::create() for authorization
     */
    public function store(Request $request): JsonResponse
    {
        // Validate branch context is set
        $this->validateBranchContextRequired($request);
        
        // Authorize - check if user can create deliveries
        $this->authorize('create', Delivery::class);
        
        $request->validate([
            'customer_id' => 'required|uuid|exists:customers,id',
            'product_variant_id' => 'required|uuid|exists:product_variants,id',
            'subscription_id' => 'nullable|uuid|exists:subscriptions,id',
            'quantity' => 'required|numeric|min:0.001',
            'unit_price' => 'required|numeric|min:0.01',
            'discount_amount' => 'nullable|numeric|min:0|max:999999.99',
            'delivery_date' => 'required|date|after_or_equal:today',
            'delivery_slot' => ['required', DeliverySlot::validationRule()],
            'delivery_note' => 'nullable|string|max:500',
        ]);

        // Determine or create a delivery_group_id for same customer/date/slot
        $existingGroupId = Delivery::query()
            ->where('customer_id', $request->customer_id)
            ->where('delivery_date', $request->delivery_date)
            ->where('delivery_slot', $request->delivery_slot)
            ->value('delivery_group_id');

        $groupId = $existingGroupId ?: (string) \Illuminate\Support\Str::uuid();

        $discountAmount = $request->discount_amount ?? 0;
        $subtotal = $request->quantity * $request->unit_price;
        $totalAmount = max(0, $subtotal - $discountAmount); // Ensure total doesn't go negative

        $branchId = $this->getBranchId($request);
        $delivery = Delivery::create([
            'business_id' => $request->user()->business_id,
            'branch_id' => $branchId,
            'delivery_group_id' => $groupId,
            'customer_id' => $request->customer_id,
            'product_variant_id' => $request->product_variant_id,
            'subscription_id' => $request->subscription_id,
            'package_quantity' => $request->quantity,
            'unit_price' => $request->unit_price,
            'discount_amount' => $discountAmount,
            'total_amount' => $totalAmount,
            'delivery_date' => $request->delivery_date,
            'delivery_slot' => $request->delivery_slot,
            'delivery_note' => $request->delivery_note,
            'status' => DeliveryStatus::PENDING,
        ]);

        $delivery->load(['customer', 'productVariant']);

        return $this->createdResponse(
            new DeliveryResource($delivery),
            'Delivery created successfully'
        );
    }

    /**
     * Display the specified delivery with complete details
     * 
     * Retrieves full delivery details including customer, product, assigned staff, and subscription info.
     * 
     * Authorization:
     * - Uses view policy (DeliveryPolicy::view)
     * - Portal Owner: Can view any delivery
     * - Business Owner: Can view deliveries in their business
     * - Manager: Can view deliveries from their branch
     * - Delivery Staff: Can view deliveries assigned to them
     * - Returns 403 if unauthorized
     * 
     * Relationships Loaded:
     * - customer: Delivery customer details
     * - productVariant: Product being delivered
     * - assignedTo: Delivery staff details (if assigned)
     * - subscription: Source subscription (if applicable)
     * 
     * Use Cases:
     * - Delivery detail page
     * - Before updating delivery status
     * - Customer inquiry about delivery
     * - Delivery performance review
     * - Dispute resolution
     * 
     * @param Request $request HTTP request
     * @param string $id Delivery UUID
     * @return JsonResponse Delivery resource with details
     * @throws \Illuminate\Database\Eloquent\ModelNotFoundException if not found
     * @throws \Illuminate\Auth\Access\AuthorizationException if unauthorized
     * @see DeliveryPolicy::view() for authorization
     */
    public function show(Request $request, string $id): JsonResponse
    {
        $delivery = Delivery::with([
            'customer', 
            'productVariant', 
            'assignedTo', 
            'subscription'
        ])->findOrFail($id);

        // Authorize using policy
        $this->authorize('view', $delivery);

        return $this->successResponse(
            new DeliveryResource($delivery),
            'Delivery retrieved successfully'
        );
    }

    /**
     * Update delivery status and details with business logic
     * 
     * Updates delivery information with intelligent status transition handling,
     * inventory tracking, and financial ledger integration.
     * 
     * Authorization:
     * - Uses update policy (DeliveryPolicy::update)
     * - Portal Owner: Can update any delivery
     * - Business Owner: Can update deliveries in their business
     * - Manager: Can update deliveries from their branch
     * - Delivery Staff: Can update deliveries assigned to them (status only)
     * 
     * Validation:
     * - status: Optional, enum (pending, assigned, out_for_delivery, delivered, failed, cancelled)
     * - delivered_quantity: Optional, numeric, 0 to package_quantity (for partial delivery)
     * - gps_latitude: Optional, numeric, -90 to 90
     * - gps_longitude: Optional, numeric, -180 to 180
     * - delivery_note: Optional, string, max 500 characters
     * 
     * Status Transition Logic:
     * Handled by handleStatusChange() method:
     * - pending → assigned: Assigns delivery staff
     * - assigned → out_for_delivery: Delivery staff starts route
     * - out_for_delivery → delivered: Completes delivery
     *   - Reduces inventory (StockMovementService)
     *   - Creates ledger entry (LedgerService)
     *   - Records GPS coordinates
     * - any → failed: Marks delivery as failed
     * - any → cancelled: Cancels delivery (no inventory/ledger impact)
     * 
     * GPS Capture:
     * - If gps_latitude and gps_longitude provided, sets gps_captured = true
     * - Used for delivery proof and route tracking
     * - Important for delivery staff accountability
     * 
     * Partial Delivery:
     * - delivered_quantity can be less than package_quantity
     * - Inventory reduced by delivered_quantity, not package_quantity
     * - Ledger charged for delivered_quantity only
     * 
     * Multi-Tenancy:
     * - Policy enforces branch_id match
     * - Cannot update delivery from different branch
     * 
     * Use Cases:
     * - Delivery staff marks as delivered
     * - Manager cancels delivery
     * - Update delivery notes
     * - Record GPS proof of delivery
     * - Handle partial delivery
     * - Mark as failed delivery
     * 
     * @param Request $request HTTP request with updates
     * @param string $id Delivery UUID
     * @return JsonResponse Updated delivery resource
     * @throws \Illuminate\Database\Eloquent\ModelNotFoundException if not found
     * @throws \Illuminate\Auth\Access\AuthorizationException if unauthorized
     * @see DeliveryPolicy::update() for authorization
     * @see handleStatusChange() for status transition logic
     */
    public function update(Request $request, string $id): JsonResponse
    {
        $delivery = Delivery::findOrFail($id);

        // Authorize using policy
        $this->authorize('update', $delivery);
        
        $user = $request->user();

        $request->validate([
            'status' => ['sometimes', DeliveryStatus::validationRule()],
            'delivered_quantity' => 'sometimes|numeric|min:0|max:' . $delivery->package_quantity,
            'gps_latitude' => 'sometimes|numeric|between:-90,90',
            'gps_longitude' => 'sometimes|numeric|between:-180,180',
            'delivery_note' => 'sometimes|string|max:500',
        ]);

        // Update fields BEFORE status handling: handleStatusChange() deducts stock via
        // deductForDelivery($delivery->fresh()), so delivered_package_count must be
        // persisted first for partial deliveries to deduct the correct quantity.
        $updateData = $request->only(['gps_latitude', 'gps_longitude', 'delivery_note']);
        if ($request->has('delivered_quantity')) {
            // Wire field stays 'delivered_quantity' (API contract);
            // map internally to the real column 'delivered_package_count' (same pattern as MobileController)
            $updateData['delivered_package_count'] = (int) $request->delivered_quantity;
        }
        $delivery->update($updateData);

        // Handle status changes with business logic
        if ($request->has('status') && $request->status !== $delivery->status) {
            $this->handleStatusChange($delivery->fresh(), $request->status, $request);
        }

        if ($request->has('gps_latitude') && $request->has('gps_longitude')) {
            $delivery->update(['gps_captured' => true]);
        }

        $delivery->load(['customer', 'productVariant', 'assignedTo']);

        return $this->successResponse(
            $delivery,
            'Delivery updated successfully'
        );
    }

    /**
     * Assign delivery to staff member
     * 
     * Assigns or reassigns delivery to specific delivery staff member.
     * Changes status to 'assigned' if currently pending.
     * 
     * Authorization:
     * - Implicit via policy (managers can assign)
     * - Portal Owner: Can assign in any branch
     * - Business Owner: Can assign in their business
     * - Manager: Can assign deliveries in their branch
     * - Delivery Staff: Cannot assign (management function)
     * 
     * Validation:
     * - assigned_to: Required, UUID, must be valid user
     * 
     * Business Rules:
     * - Can only assign deliveries with status: pending or assigned
     * - Cannot reassign delivered/failed/cancelled deliveries
     * - Validates delivery belongs to user's business and branch
     * - Returns 403 if cross-branch assignment attempt
     * 
     * Assignment Process:
     * - Calls AutoAssignmentService::reassignDelivery()
     * - Updates assigned_to field
     * - Changes status to 'assigned' if was 'pending'
     * - Logs assignment activity
     * 
     * Use Cases:
     * - Initial delivery staff assignment
     * - Reassignment due to staff unavailability
     * - Load balancing between delivery staff
     * - Replace staff member
     * 
     * @param Request $request HTTP request with assigned_to
     * @param string $id Delivery UUID
     * @return JsonResponse Updated delivery with assigned staff
     * @throws \Illuminate\Validation\ValidationException if validation fails
     * @see AutoAssignmentService::reassignDelivery()
     */
    public function assign(Request $request, string $id): JsonResponse
    {
        $request->validate([
            'assigned_to' => 'required|uuid|exists:users,id',
        ]);

        $user = $request->user();
        $delivery = Delivery::findOrFail($id);

        // Verify delivery belongs to user's authorized scope
        $branchId = $this->getBranchId($request);
        
        // Check business access first
        if ($delivery->business_id !== $user->business_id && !$user->hasRole('portal_owner')) {
            return $this->forbiddenResponse('Unauthorized access to delivery from different business');
        }
        
        // If specific branch context, verify resource belongs to that branch
        if ($branchId && $delivery->branch_id !== $branchId) {
            return $this->forbiddenResponse('Unauthorized access to delivery from different branch');
        }
        
        // For managers/staff without explicit context, verify they can access their assigned branch
        if (!$branchId && !$user->hasAnyRole(['portal_owner', 'business_owner'])) {
            if ($delivery->branch_id !== $user->branch_id) {
                return $this->forbiddenResponse('Unauthorized access to delivery from different branch');
            }
        }

        if (!in_array($delivery->status, [DeliveryStatus::PENDING, DeliveryStatus::ASSIGNED])) {
            return $this->errorResponse(
                'Cannot reassign delivery with status: ' . $delivery->status,
                400
            );
        }

        $this->assignmentService->reassignDelivery($id, $request->assigned_to);

        $delivery->refresh()->load(['assignedTo']);

        return $this->successResponse(
            new DeliveryResource($delivery),
            'Delivery assigned successfully'
        );
    }

    /**
     * Reassign delivery to a different staff member (alias of assign)
     */
    public function reassign(Request $request, string $id): JsonResponse
    {
        return $this->assign($request, $id);
    }

    /**
     * Auto-assign pending deliveries for a date
     * 
     * Automatically assigns all pending deliveries for specified date to available delivery staff.
     * Uses intelligent algorithm to balance workload and optimize routes.
     * 
     * Authorization:
     * - Manager-level access required
     * - Portal Owner: Can auto-assign for any branch
     * - Business Owner: Can auto-assign for any branch in their business
     * - Manager: Can auto-assign for their branch
     * 
     * Validation:
     * - date: Required, valid date
     * 
     * Auto-Assignment Algorithm:
     * - Finds all pending deliveries for specified date and branch
     * - Identifies available delivery staff (active, assigned to branch)
     * - Distributes deliveries evenly across staff
     * - Considers delivery slot (morning/evening)
     * - Optimizes for route efficiency if GPS data available
     * - Updates all assigned deliveries' status to 'assigned'
     * 
     * Branch Context:
     * - Uses portal_branch_context for owners
     * - Uses user.branch_id for managers
     * - Cannot auto-assign across branches
     * 
     * Response:
     * - Returns count of successfully assigned deliveries
     * 
     * Use Cases:
     * - Daily morning assignment before dispatch
     * - Bulk assignment after delivery generation
     * - Reassignment after staff changes
     * - Emergency redistribution
     * 
     * @param Request $request HTTP request with date
     * @return JsonResponse Assignment summary with count
     * @throws \Illuminate\Validation\ValidationException if validation fails
     * @see AutoAssignmentService::assignPendingDeliveries()
     */
    public function autoAssign(Request $request): JsonResponse
    {
        $request->validate([
            'date' => 'required|date',
        ]);

        $user = $request->user();
        $date = \Carbon\Carbon::parse($request->date);
        
        // Get branch context from middleware or user's branch
        $branchId = $request->attributes->get('portal_branch_context') ?? $user->branch_id;
        
        $assigned = $this->assignmentService->assignPendingDeliveries(
            $date,
            null, // slot filter
            $branchId,
            $user->business_id // Add business_id parameter
        );

        return $this->successResponse(
            ['assigned_count' => $assigned],
            "Successfully assigned {$assigned} deliveries"
        );
    }

    /**
     * Generate deliveries for a specific date from subscriptions
     * 
     * Automatically creates delivery records from active subscriptions for specified date.
     * CRITICAL operation that drives daily delivery automation.
     * 
     * Authorization:
     * - Manager-level access required
     * - Portal Owner: Can generate for any branch
     * - Business Owner: Can generate for any branch in their business
     * - Manager: Can generate for their branch
     * 
     * Validation:
     * - date: Required, valid date
     * - slot: Optional, enum (morning, evening, both) - default: both
     * - branch_id: Optional, UUID (for owners)
     * 
     * Generation Process:
     * 1. Find all active subscriptions for the branch
     * 2. Filter by delivery schedule (checks if delivery should occur on this date)
     * 3. Filter by delivery slot (morning/evening/both)
     * 4. Skip if delivery already exists for customer+date+slot
     * 5. Create delivery record with:
     *    - customer_id from subscription
     *    - product_variant_id from subscription
     *    - quantity from subscription.package_quantity
     *    - unit_price from current product price
     *    - status: PENDING
     * 6. Group deliveries by customer+date+slot (delivery_group_id)
     * 
     * Schedule Evaluation:
     * - DAILY: Generates every day
     * - ALTERNATE: Every other day from start_date
     * - WEEKLY: Specific days of week
     * - INTERVAL: Every N days
     * - Respects excluded_dates (skips holidays/vacations)
     * - Respects subscription start_date and end_date
     * 
     * Branch Context:
     * - Uses portal_branch_context for owners
     * - Uses branch_id parameter if provided
     * - Uses user.branch_id for managers
     * 
     * Response:
     * - deliveries_created: Total count
     * - morning: Morning slot count
     * - evening: Evening slot count
     * - slot_requested: Which slot was requested
     * 
     * Use Cases:
     * - Daily automated delivery generation (scheduled job)
     * - Manual regeneration after subscription changes
     * - Advance generation for upcoming dates
     * - Slot-specific generation (morning only, evening only)
     * 
     * Important Notes:
     * - Idempotent: Won't create duplicates if run multiple times
     * - Respects subscription pause status (skips paused subscriptions)
     * - Skips inactive customers
     * - Uses current price from product_prices table
     * 
     * @param Request $request HTTP request with date and optional slot
     * @return JsonResponse Generation summary with counts
     * @throws \Illuminate\Validation\ValidationException if validation fails
     * @see DeliveryGeneratorService::generateForDate()
     */
    public function generateForDate(Request $request): JsonResponse
    {
        $request->validate([
            'date' => 'required|date',
            'slot' => ['sometimes', 'in:morning,evening,both'],
            'branch_id' => 'sometimes|uuid|exists:branches,id',
        ]);

        $user = $request->user();
        $date = Carbon::parse($request->date);
        $slot = $request->input('slot', 'both'); // Default to both if not specified
        
        // Get branch context using standard method (no fallback to user->branch_id)
        $branchId = $this->getBranchId($request);
        
        // Convert 'both' to null for the service method
        $slotFilter = $slot === 'both' ? null : $slot;
        
        $deliveries = $this->generator->generateForDate($date, $slotFilter, $branchId, $user->business_id);

        $morning = $deliveries->where('delivery_slot', 'morning')->count();
        $evening = $deliveries->where('delivery_slot', 'evening')->count();

        $message = match($slot) {
            'morning' => "Morning deliveries generated successfully",
            'evening' => "Evening deliveries generated successfully", 
            'both' => "Deliveries generated successfully",
            default => "Deliveries generated successfully"
        };

        return $this->successResponse([
            'deliveries_created' => $deliveries->count(),
            'morning' => $morning,
            'evening' => $evening,
            'slot_requested' => $slot,
        ], $message);
    }

    /**
     * Mobile: Get deliveries assigned to the authenticated staff member
     * 
     * Retrieves deliveries assigned to logged-in delivery staff for mobile app.
     * Includes payment status indicator for delivery staff reference.
     * 
     * Authorization:
     * - Delivery staff only (can only see their own assignments)
     * - Authenticated user's deliveries only
     * 
     * Validation:
     * - date: Optional, valid date (defaults to today)
     * - slot: Optional, enum (morning, evening)
     * 
     * Filtering:
     * - Automatically filtered by assigned_to = authenticated user
     * - Filtered by delivery_date (defaults to today)
     * - Optional slot filter (morning/evening)
     * 
     * Relationships Loaded:
     * - customer: Customer name, phone, address (for delivery)
     * - productVariant: Product name, unit (what to deliver)
     * - subscription: Billing type for payment status (removed from response)
     * 
     * Payment Status Logic:
     * - Prepaid: Customer has paid in advance (no collection needed)
     * - Paid: Pay-per-parcel, already paid (no collection needed)
     * - Due: Postpaid, payment due (may need to collect)
     * - Helps delivery staff know if cash collection required
     * 
     * Sorting:
     * - Primary: delivery_slot (morning first, then evening)
     * - Secondary: customer_id (groups deliveries by customer)
     * 
     * Mobile Optimization:
     * - Removes subscription object (not needed in mobile app)
     * - Adds payment_status field for delivery staff
     * - Returns flat array (no pagination)
     * - Lightweight response for mobile data usage
     * 
     * Use Cases:
     * - Mobile app delivery list
     * - Delivery staff daily route
     * - Check assigned deliveries
     * - Delivery progress tracking
     * 
     * @param Request $request HTTP request with optional date/slot
     * @return JsonResponse Array of assigned deliveries
     */
    public function assignedDeliveries(Request $request): JsonResponse
    {
        $request->validate([
            'date' => 'sometimes|date',
            'slot' => ['sometimes', DeliverySlot::validationRule()],
        ]);

        $userId = $request->user()->id;
        $date = $request->get('date', now()->toDateString());

        $query = Delivery::query()
            ->where('assigned_to', $userId)
            ->where('delivery_date', $date)
            ->with(['customer', 'productVariant', 'subscription']);

        if ($request->has('slot')) {
            $query->where('delivery_slot', $request->slot);
        }

        $deliveries = $query->orderBy('delivery_slot')->orderBy('customer_id')->get();

        // Add payment_status for delivery staff (without amounts) - Clarification #1
        $deliveries->transform(function ($delivery) {
            $paymentStatus = 'Due'; // default
            
            if ($delivery->subscription) {
                $billingType = $delivery->subscription->billing_type;
                if ($billingType === 'prepaid') {
                    $paymentStatus = 'Prepaid';
                } elseif ($billingType === 'pay_per_parcel') {
                    $paymentStatus = 'Paid'; // Assume paid per parcel
                } else {
                    $paymentStatus = 'Due'; // Postpaid
                }
            }
            
            $delivery->payment_status = $paymentStatus;
            // Remove subscription from response (not needed in mobile)
            unset($delivery->subscription);
            
            return $delivery;
        });

        return $this->successResponse($deliveries, 'Assigned deliveries retrieved successfully');
    }

    /**
     * Mobile: Update delivery status (supports partial quantities and GPS)
     */
    public function updateStatus(Request $request, string $id): JsonResponse
    {
        $user = $request->user();
        $delivery = Delivery::findOrFail($id);

        // Verify delivery belongs to user's authorized scope
        $branchId = $this->getBranchId($request);
        
        // Check business access first
        if ($delivery->business_id !== $user->business_id && !$user->hasRole('portal_owner')) {
            return $this->forbiddenResponse('Unauthorized access to delivery from different business');
        }
        
        // If specific branch context, verify resource belongs to that branch
        if ($branchId && $delivery->branch_id !== $branchId) {
            return $this->forbiddenResponse('Unauthorized access to delivery from different branch');
        }
        
        // For managers/staff without explicit context, verify they can access their assigned branch
        if (!$branchId && !$user->hasAnyRole(['portal_owner', 'business_owner'])) {
            if ($delivery->branch_id !== $user->branch_id) {
                return $this->forbiddenResponse('Unauthorized access to delivery from different branch');
            }
        }

        $request->validate([
            'status' => ['required', DeliveryStatus::validationRule()],
            'delivered_quantity' => 'sometimes|numeric|min:0|max:' . $delivery->package_quantity,
            'gps_latitude' => 'sometimes|nullable|numeric|between:-90,90',
            'gps_longitude' => 'sometimes|nullable|numeric|between:-180,180',
            'delivery_note' => 'sometimes|nullable|string|max:500',
        ]);

        // Update fields before status handling (for accurate amounts).
        // Map wire field 'delivered_quantity' -> real column 'delivered_package_count'
        $updateData = $request->only(['gps_latitude', 'gps_longitude', 'delivery_note']);
        if ($request->has('delivered_quantity')) {
            $updateData['delivered_package_count'] = (int) $request->delivered_quantity;
        }
        $delivery->update($updateData);
        if ($request->has('gps_latitude') || $request->has('gps_longitude')) {
            $delivery->update(['gps_captured' => !is_null($request->gps_latitude) && !is_null($request->gps_longitude)]);
        }

        // Handle business rules for status change
        if ($request->status !== $delivery->status) {
            $this->handleStatusChange($delivery->fresh(), $request->status, $request);
        }

        $delivery->refresh()->load(['customer', 'productVariant']);

        return $this->successResponse(
            $delivery,
            'Delivery status updated'
        );
    }

    /**
     * Mobile: Sync batch of delivery status updates (offline-first)
     */
    public function syncBatch(Request $request): JsonResponse
    {
        $request->validate([
            'updates' => 'required|array|min:1',
            'updates.*.delivery_id' => 'required|uuid|exists:deliveries,id',
            'updates.*.status' => ['required', Rule::in(['pending','assigned','delivered','failed','cancelled'])],
            'updates.*.delivered_quantity' => 'sometimes|numeric|min:0',
            'updates.*.gps_latitude' => 'sometimes|nullable|numeric|between:-90,90',
            'updates.*.gps_longitude' => 'sometimes|nullable|numeric|between:-180,180',
            'updates.*.delivery_note' => 'sometimes|nullable|string|max:500',
        ]);

        $results = [ 'success' => 0, 'failed' => 0, 'errors' => [] ];

        foreach ($request->updates as $update) {
            try {
                $delivery = Delivery::findOrFail($update['delivery_id']);
                $updateRequest = new Request($update);
                // Reuse logic
                $this->updateStatus($updateRequest, $delivery->id);
                $results['success']++;
            } catch (\Throwable $e) {
                $results['failed']++;
                $results['errors'][] = [
                    'delivery_id' => $update['delivery_id'],
                    'message' => $e->getMessage(),
                ];
            }
        }

        return $this->successResponse(
            $results,
            'Batch sync processed'
        );
    }

    /**
     * Get delivery statistics for a date
     */
    public function stats(Request $request): JsonResponse
    {
        $request->validate([
            'date' => 'sometimes|date',
        ]);

        $date = $request->get('date', now()->toDateString());
        $user = $request->user();
        
        $query = Delivery::where('delivery_date', $date);
        
        // Apply business and branch filtering based on user role
        if ($user->hasRole('portal_owner')) {
            // Portal owners can filter by branch context
            $branchId = $request->attributes->get('portal_branch_context') ?? $request->input('branch_id');
            
            if ($branchId) {
                $query->where('branch_id', $branchId);
            }
            // If no branch context, don't filter (show all)
        } else {
            // Business owners and regular users are restricted to their branch context
            $query->where('business_id', $user->business_id);
            $branchIdToUse = $this->getBranchId($request);
            $query->where('branch_id', $branchIdToUse);
        }
        
        $stats = $query->selectRaw('
                delivery_slot,
                status,
                COUNT(*) as count,
                SUM(total_amount) as total_amount,
                SUM(CASE WHEN delivered_package_count IS NOT NULL THEN delivered_package_count * unit_price ELSE total_amount END) as actual_amount
            ')
            ->groupBy(['delivery_slot', 'status'])
            ->get();

        $summary = [
            'date' => $date,
            'total_deliveries' => $stats->sum('count'),
            'total_amount' => $stats->sum('total_amount'),
            'actual_amount' => $stats->sum('actual_amount'),
            'morning' => ['count' => 0, 'amount' => 0],
            'evening' => ['count' => 0, 'amount' => 0],
            'by_status' => [
                'pending' => 0,
                'assigned' => 0,
                'delivered' => 0,
                'failed' => 0,
                'cancelled' => 0,
            ]
        ];

        foreach ($stats as $stat) {
            $summary[$stat->delivery_slot]['count'] += $stat->count;
            $summary[$stat->delivery_slot]['amount'] += $stat->actual_amount;
            $summary['by_status'][$stat->status] += $stat->count;
        }

        return $this->successResponse($summary, 'Delivery statistics retrieved successfully');
    }

    /**
     * Handle status change business logic
     * 
     * CRITICAL: Delivery status update with transaction atomicity
     * Ensures that status change, stock deduction, and ledger update happen atomically.
     * If any operation fails, all changes are rolled back to maintain data integrity.
     */
    private function handleStatusChange(Delivery $delivery, string $newStatus, Request $request): void
    {
        switch ($newStatus) {
            case 'delivered':
                // TRANSACTION: Wrap all 3 operations for atomicity
                // 1. Update delivery status
                // 2. Deduct stock from inventory
                // 3. Record in customer ledger
                // If ANY fails, ALL roll back (prevents financial inconsistency)
                DB::transaction(function () use ($delivery, $newStatus) {
                    // Step 1: Update status FIRST before stock deduction
                    $delivery->update([
                        'status' => $newStatus,
                        'completed_at' => now(),
                    ]);
                    
                    // Step 2: Stock deduction only happens on delivered status
                    // This service has its own transaction, but wrapping here ensures overall atomicity
                    $this->stockService->deductForDelivery($delivery->fresh());
                    
                    // Step 3: Record in customer ledger based on subscription billing type
                    if ($delivery->subscription) {
                        $billingType = $delivery->subscription->billing_type;
                        $actualAmount = $delivery->getActualDeliveredAmount();
                        
                        if (in_array($billingType, ['prepaid', 'postpaid'])) {
                            $this->ledgerService->recordDelivery(
                                $delivery->customer_id,
                                $delivery->id,
                                $actualAmount,
                                $billingType,
                                now()
                            );
                        }
                    }
                });
                break;

            case 'failed':
            case 'cancelled':
                // Failed/cancelled deliveries are never billed
                // No transaction needed - single operation only
                $delivery->update([
                    'status' => $newStatus,
                    'completed_at' => now(),
                ]);
                break;

            default:
                // Simple status change - no transaction needed
                $delivery->update(['status' => $newStatus]);
                break;
        }
    }

    /**
     * Get delivery receipt PDF
     */
    public function pdf(Delivery $delivery)
    {
        $delivery->load(['customer', 'productVariant']);
        
        // Generate PDF using Spatie Laravel PDF
        $pdf = Pdf::view('pdfs.delivery-receipt', ['delivery' => $delivery])
            ->format('a4')
            ->margins(15, 15, 15, 15)
            ->name('delivery-receipt-' . $delivery->id . '.pdf');
            
        return $pdf;
    }
}
