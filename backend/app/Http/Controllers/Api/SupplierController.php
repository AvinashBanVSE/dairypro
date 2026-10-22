<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api;

use App\Helpers\DateHelper;
use App\Http\Controllers\Controller;
use App\Http\Resources\SupplierResource;
use App\Http\Traits\ApiResponse;
use App\Models\Supplier;
use App\Services\Accounting\SupplierLedgerService;
use App\Traits\ValidateBranchContext;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/**
 * SupplierController - Supplier/vendor management
 *
 * Manages suppliers with ledger integration for purchase tracking.
 * Supports dairy farmers, branded companies, and other supplier types.
 *
 * Features: Supplier CRUD, ledger integration, payment terms, transaction validation.
 * Authorization: Managers and accountants control suppliers.
 * Multi-Tenancy: Branch-scoped with business_id isolation.
 *
 * @see App\Services\Accounting\SupplierLedgerService
 * @see App\Policies\SupplierPolicy
 */
class SupplierController extends Controller
{
    use ApiResponse, ValidateBranchContext;

    public function __construct(
        private SupplierLedgerService $ledgerService
    ) {}

    /**
     * Display a listing of suppliers
     */
    public function index(Request $request): JsonResponse
    {
        $request->validate([
            'supplier_type' => 'sometimes|in:farmer,branded_company,other',
            'payment_terms' => 'sometimes|in:cash,credit,advance',
            'is_active' => 'sometimes|boolean',
            'search' => 'sometimes|string|max:255',
            'per_page' => 'sometimes|integer|min:1|max:100',
            'all_branches' => 'sometimes|string|in:true,false',
        ]);

        $user = $request->user();
        $businessId = $request->attributes->get('portal_business_context');
        $branchId = $this->getBranchId($request);
        $query = Supplier::query()->with(['branch']);

        // Handle different modes for filtering suppliers

        // MODE 1: Portal Owner in Portal Mode (no business selected) - show ALL suppliers across ALL businesses
        if ($user->hasRole('portal_owner') && ! $businessId) {
            // No filters - show all suppliers across all businesses
            // This intentionally has no where clause to show all suppliers
        }
        // MODE 2: Business Mode - business selected, no branch OR all_branches=true parameter
        elseif (($user->hasRole('portal_owner') || $user->hasRole('business_owner')) &&
                (($businessId && ! $branchId) ||
                 ($request->boolean('all_branches') && ($user->hasRole('business_owner') || $user->hasRole('portal_owner'))))) {
            // Filter by business_id only to show all suppliers from all branches of this business
            if ($businessId) {
                $query->where('business_id', $businessId);
            }
        }
        // MODE 3: Branch Mode - filter by specific branch_id
        elseif ($branchId) {
            // Filter to show only suppliers from this specific branch
            $query->where('branch_id', $branchId);
        }

        // Apply filters
        if ($request->has('supplier_type')) {
            $query->where('supplier_type', $request->supplier_type);
        }

        if ($request->has('payment_terms')) {
            $query->where('payment_terms', $request->payment_terms);
        }

        if ($request->has('is_active')) {
            $query->where('is_active', $request->is_active);
        }

        if ($request->has('search')) {
            $search = $request->search;
            $query->where(function ($q) use ($search) {
                $q->where('name', 'like', "%{$search}%")
                    ->orWhere('supplier_code', 'like', "%{$search}%")
                    ->orWhere('phone', 'like', "%{$search}%");
            });
        }

        $suppliers = $query->orderBy('name')
            ->paginate($request->get('per_page', 20));

        return $this->successResponse(
            SupplierResource::collection($suppliers)->response()->getData(true)
        );
    }

    /**
     * Store a newly created supplier
     */
    public function store(Request $request): JsonResponse
    {
        // Validate branch context is set
        $this->validateBranchContextRequired($request);

        // Authorize - check if user can create suppliers
        $this->authorize('create', Supplier::class);

        $user = $request->user();
        $branchId = $this->getBranchId($request);

        // Resolve owning business from the active branch first (portal owners / staff
        // may not carry business_id on the user row); the code uniqueness scope depends on it
        $businessId = $user->business_id ?? \App\Models\Branch::find($branchId)?->business_id;

        $request->validate([
            'supplier_code' => [
                'nullable', 'string', 'max:50',
                Rule::unique('suppliers', 'supplier_code')->where(fn ($q) => $q
                    ->where('business_id', $businessId)
                    ->whereNull('deleted_at')),
            ],
            'name' => 'required|string|max:255',
            'contact_person' => 'nullable|string|max:255',
            'phone' => 'required|string|max:20',
            'alternate_phone' => 'nullable|string|max:20',
            'email' => 'nullable|email|max:255',
            'address' => 'required|string',
            'supplier_type' => 'required|in:farmer,branded_company,other',
            'payment_terms' => 'required|in:cash,credit,advance',
            'credit_days' => 'nullable|integer|min:1|max:365',
            'credit_limit' => 'nullable|numeric|min:0',
            'is_active' => 'boolean',
            'notes' => 'nullable|string',
        ]);

        // Auto-generate a readable supplier code when none is provided (SUP-{biz}-{seq})
        $supplierCode = $request->supplier_code;
        if (! $supplierCode && $businessId) {
            $business = \App\Models\Business::find($businessId);
            $supplierCode = app(\App\Services\CodeGeneratorService::class)->supplierCode($business);
        }

        $supplier = Supplier::create([
            'business_id' => $businessId,
            'branch_id' => $branchId,
            'supplier_code' => $supplierCode,
            'name' => $request->name,
            'contact_person' => $request->contact_person,
            'phone' => $request->phone,
            'alternate_phone' => $request->alternate_phone,
            'email' => $request->email,
            'address' => $request->address,
            'supplier_type' => $request->supplier_type,
            'payment_terms' => $request->payment_terms,
            'credit_days' => $request->credit_days ?? 30,
            'credit_limit' => $request->credit_limit,
            'is_active' => $request->get('is_active', true),
            'notes' => $request->notes,
        ]);

        return $this->createdResponse(
            new SupplierResource($supplier->load(['branch'])),
            'Supplier created successfully'
        );
    }

    /**
     * Display the specified supplier
     */
    public function show(Supplier $supplier): JsonResponse
    {
        $this->authorize('view', $supplier);

        return $this->successResponse(
            new SupplierResource($supplier->load(['branch']))
        );
    }

    /**
     * Update the specified supplier
     */
    public function update(Request $request, Supplier $supplier): JsonResponse
    {
        $this->authorize('update', $supplier);

        $request->validate([
            'supplier_code' => [
                'nullable',
                'string',
                'max:50',
                Rule::unique('suppliers', 'supplier_code')
                    ->ignore($supplier->id)
                    ->where(fn ($q) => $q
                        ->where('business_id', $supplier->business_id)
                        ->whereNull('deleted_at')),
            ],
            'name' => 'required|string|max:255',
            'contact_person' => 'nullable|string|max:255',
            'phone' => 'required|string|max:20',
            'alternate_phone' => 'nullable|string|max:20',
            'email' => 'nullable|email|max:255',
            'address' => 'required|string',
            'supplier_type' => 'required|in:farmer,branded_company,other',
            'payment_terms' => 'required|in:cash,credit,advance',
            'credit_days' => 'nullable|integer|min:1|max:365',
            'credit_limit' => 'nullable|numeric|min:0',
            'is_active' => 'boolean',
            'notes' => 'nullable|string',
        ]);

        $supplier->update([
            'supplier_code' => $request->supplier_code ?: $supplier->supplier_code,
            'name' => $request->name,
            'contact_person' => $request->contact_person,
            'phone' => $request->phone,
            'alternate_phone' => $request->alternate_phone,
            'email' => $request->email,
            'address' => $request->address,
            'supplier_type' => $request->supplier_type,
            'payment_terms' => $request->payment_terms,
            'credit_days' => $request->credit_days ?? 30,
            'credit_limit' => $request->credit_limit,
            'is_active' => $request->get('is_active', true),
            'notes' => $request->notes,
        ]);

        return $this->successResponse(
            new SupplierResource($supplier->load(['branch'])),
            'Supplier updated successfully'
        );
    }

    /**
     * Remove the specified supplier
     */
    public function destroy(Supplier $supplier): JsonResponse
    {
        $this->authorize('delete', $supplier);

        // Check if supplier has any transactions
        if ($supplier->purchaseOrders()->count() > 0) {
            return $this->errorResponse(
                'Cannot delete supplier with existing purchase orders',
                400
            );
        }

        if ($supplier->goodsReceipts()->count() > 0) {
            return $this->errorResponse(
                'Cannot delete supplier with existing goods receipts',
                400
            );
        }

        $supplier->delete();

        return $this->successResponse(null, 'Supplier deleted successfully');
    }

    /**
     * Get supplier statistics
     *
     * Handles multi-tenancy modes:
     * - Portal Mode: All suppliers across all businesses
     * - Business Mode: All suppliers in selected business (all branches)
     * - Branch Mode: Suppliers in specific branch
     */
    public function statistics(Request $request): JsonResponse
    {
        $user = $request->user();
        $businessId = $request->attributes->get('portal_business_context');
        $branchId = $request->attributes->get('portal_branch_context');

        $query = Supplier::query();

        // MODE 1: Portal Owner in Portal Mode (no business selected)
        if ($user->hasRole('portal_owner') && ! $businessId) {
            // No filters - show all suppliers across all businesses
        }
        // MODE 2: Business Mode - business selected, no branch
        elseif (($user->hasRole('portal_owner') || $user->hasRole('business_owner')) &&
                ($businessId && ! $branchId)) {
            // Filter by business_id to show all suppliers from all branches of this business
            $query->where('business_id', $businessId);
        }
        // MODE 3: Branch Mode - specific branch selected
        elseif ($branchId) {
            $query->where('branch_id', $branchId);
        }
        // Fallback for regular staff (locked to their branch)
        else {
            $fallbackBranchId = $this->getBranchId($request);
            if ($fallbackBranchId) {
                $query->where('branch_id', $fallbackBranchId);
            }
        }

        $stats = [
            'total_suppliers' => (clone $query)->count(),
            'active_suppliers' => (clone $query)->where('is_active', true)->count(),
            'inactive_suppliers' => (clone $query)->where('is_active', false)->count(),
            'by_type' => (clone $query)
                ->selectRaw('supplier_type, COUNT(*) as count')
                ->groupBy('supplier_type')
                ->pluck('count', 'supplier_type'),
            'by_payment_terms' => (clone $query)
                ->selectRaw('payment_terms, COUNT(*) as count')
                ->groupBy('payment_terms')
                ->pluck('count', 'payment_terms'),
            'outstanding_balance' => (clone $query)
                ->where('current_balance', '>', 0)
                ->sum('current_balance'),
        ];

        return $this->successResponse($stats);
    }

    /**
     * Get supplier ledger
     */
    public function ledger(Request $request, Supplier $supplier): JsonResponse
    {
        $this->authorize('view', $supplier);

        $request->validate([
            'from_date' => 'sometimes|date',
            'to_date' => 'sometimes|date|after_or_equal:from_date',
        ]);

        $fromDate = $request->from_date ? \Carbon\Carbon::parse($request->from_date) : null;
        $toDate = $request->to_date ? \Carbon\Carbon::parse($request->to_date) : null;

        $ledger = $this->ledgerService->getLedgerStatement(
            $supplier->id,
            $fromDate,
            $toDate
        );

        return $this->successResponse($ledger);
    }

    /**
     * Get suppliers with outstanding balances
     */
    public function outstanding(Request $request): JsonResponse
    {
        $branchId = $this->getBranchId($request);
        $outstanding = $this->ledgerService->getSuppliersWithOutstandingBalances();

        // Filter by branch
        $outstanding = array_filter($outstanding, function ($supplier) use ($branchId) {
            return Supplier::find($supplier['supplier_id'])->branch_id === $branchId;
        });

        return $this->successResponse(array_values($outstanding));
    }

    /**
     * Get supplier performance analytics - detailed metrics
     */
    public function performance(Request $request, Supplier $supplier): JsonResponse
    {
        $this->authorize('view', $supplier);

        $request->validate([
            'from_date' => 'sometimes|date',
            'to_date' => 'sometimes|date|after_or_equal:from_date',
        ]);

        $fromDate = $request->from_date ? DateHelper::parse($request->from_date) : DateHelper::now()->subMonths(6);
        $toDate = $request->to_date ? DateHelper::parse($request->to_date) : DateHelper::now();

        // Get all POs and GRs in period
        $purchaseOrders = $supplier->purchaseOrders()
            ->where('order_date', '>=', $fromDate)
            ->where('order_date', '<=', $toDate)
            ->with(['items', 'goodsReceipts.items'])
            ->get();

        $goodsReceipts = $supplier->goodsReceipts()
            ->where('receipt_date', '>=', $fromDate)
            ->where('receipt_date', '<=', $toDate)
            ->get();

        // Calculate metrics
        $totalOrders = $purchaseOrders->count();
        $completedOrders = $purchaseOrders->whereIn('status', ['received', 'partial'])->count();
        $cancelledOrders = $purchaseOrders->where('status', 'cancelled')->count();

        // Order Fulfillment Rate
        $orderFulfillmentRate = $totalOrders > 0
            ? round(($completedOrders / $totalOrders) * 100, 2)
            : 0;

        // On-time Delivery Rate (GRs within expected delivery date)
        $ordersWithExpectedDate = $purchaseOrders->whereNotNull('expected_delivery_date');
        $onTimeDeliveries = 0;
        $lateDeliveries = 0;

        foreach ($ordersWithExpectedDate as $po) {
            $firstGR = $po->goodsReceipts->sortBy('receipt_date')->first();
            if ($firstGR) {
                if ($firstGR->receipt_date <= $po->expected_delivery_date) {
                    $onTimeDeliveries++;
                } else {
                    $lateDeliveries++;
                }
            }
        }

        $deliveriesWithTracking = $onTimeDeliveries + $lateDeliveries;
        $onTimeDeliveryRate = $deliveriesWithTracking > 0
            ? round(($onTimeDeliveries / $deliveriesWithTracking) * 100, 2)
            : null;

        // Average Lead Time (days between PO and first GR)
        $leadTimes = [];
        foreach ($purchaseOrders as $po) {
            $firstGR = $po->goodsReceipts->sortBy('receipt_date')->first();
            if ($firstGR) {
                $leadTimes[] = $po->order_date->diffInDays($firstGR->receipt_date);
            }
        }
        $avgLeadTime = count($leadTimes) > 0 ? round(array_sum($leadTimes) / count($leadTimes), 1) : null;

        // Quality Acceptance Rate (processed GRs vs reversed/cancelled)
        $totalGRs = $goodsReceipts->count();
        $processedGRs = $goodsReceipts->where('status', 'processed')->count();
        $cancelledGRs = $goodsReceipts->where('status', 'cancelled')->count();
        $reversedGRs = $goodsReceipts->where('status', 'reversed')->count();

        $qualityAcceptanceRate = $totalGRs > 0
            ? round(($processedGRs / $totalGRs) * 100, 2)
            : null;

        // Price Consistency (coefficient of variation in unit costs)
        $unitCosts = [];
        foreach ($goodsReceipts as $gr) {
            foreach ($gr->items as $item) {
                $unitCosts[] = (float) $item->unit_cost;
            }
        }

        $priceConsistency = null;
        if (count($unitCosts) > 1) {
            $mean = array_sum($unitCosts) / count($unitCosts);
            $variance = array_sum(array_map(function ($x) use ($mean) {
                return pow($x - $mean, 2);
            }, $unitCosts)) / count($unitCosts);
            $stdDev = sqrt($variance);
            $priceConsistency = $mean > 0 ? round((1 - ($stdDev / $mean)) * 100, 2) : null;
        }

        // Monthly Trend
        $monthlyTrend = [];
        $currentMonth = $fromDate->copy();
        while ($currentMonth <= $toDate) {
            $monthStart = $currentMonth->copy()->startOfMonth();
            $monthEnd = $currentMonth->copy()->endOfMonth();

            $monthOrders = $purchaseOrders->filter(function ($po) use ($monthStart, $monthEnd) {
                return $po->order_date >= $monthStart && $po->order_date <= $monthEnd;
            });

            $monthGRs = $goodsReceipts->filter(function ($gr) use ($monthStart, $monthEnd) {
                return $gr->receipt_date >= $monthStart && $gr->receipt_date <= $monthEnd;
            });

            $monthlyTrend[] = [
                'month' => $currentMonth->format('Y-m'),
                'orders_count' => $monthOrders->count(),
                'orders_amount' => (float) $monthOrders->sum('total_amount'),
                'receipts_count' => $monthGRs->count(),
                'receipts_amount' => (float) $monthGRs->sum('total_amount'),
            ];

            $currentMonth->addMonth();
        }

        // Calculate overall score (weighted average)
        $scores = [];
        if ($orderFulfillmentRate !== null) {
            $scores[] = $orderFulfillmentRate;
        }
        if ($onTimeDeliveryRate !== null) {
            $scores[] = $onTimeDeliveryRate;
        }
        if ($qualityAcceptanceRate !== null) {
            $scores[] = $qualityAcceptanceRate;
        }
        if ($priceConsistency !== null && $priceConsistency > 0) {
            $scores[] = min($priceConsistency, 100);
        }

        $overallScore = count($scores) > 0 ? round(array_sum($scores) / count($scores), 1) : null;

        // Performance rating based on score
        $rating = 'N/A';
        if ($overallScore !== null) {
            if ($overallScore >= 90) {
                $rating = 'Excellent';
            } elseif ($overallScore >= 75) {
                $rating = 'Good';
            } elseif ($overallScore >= 60) {
                $rating = 'Average';
            } elseif ($overallScore >= 40) {
                $rating = 'Below Average';
            } else {
                $rating = 'Poor';
            }
        }

        return $this->successResponse([
            'supplier' => [
                'id' => $supplier->id,
                'name' => $supplier->name,
                'supplier_code' => $supplier->supplier_code,
                'supplier_type' => $supplier->supplier_type,
            ],
            'period' => [
                'from' => $fromDate->format('Y-m-d'),
                'to' => $toDate->format('Y-m-d'),
            ],
            'metrics' => [
                'order_fulfillment_rate' => $orderFulfillmentRate,
                'on_time_delivery_rate' => $onTimeDeliveryRate,
                'quality_acceptance_rate' => $qualityAcceptanceRate,
                'price_consistency' => $priceConsistency,
                'avg_lead_time_days' => $avgLeadTime,
            ],
            'summary' => [
                'total_orders' => $totalOrders,
                'completed_orders' => $completedOrders,
                'cancelled_orders' => $cancelledOrders,
                'total_receipts' => $totalGRs,
                'processed_receipts' => $processedGRs,
                'reversed_receipts' => $reversedGRs,
                'on_time_deliveries' => $onTimeDeliveries,
                'late_deliveries' => $lateDeliveries,
            ],
            'overall_score' => $overallScore,
            'rating' => $rating,
            'monthly_trend' => $monthlyTrend,
        ]);
    }

    /**
     * Get supplier purchase history - comprehensive view of all transactions
     */
    public function purchaseHistory(Request $request, Supplier $supplier): JsonResponse
    {
        $this->authorize('view', $supplier);

        $request->validate([
            'from_date' => 'sometimes|date',
            'to_date' => 'sometimes|date|after_or_equal:from_date',
            'type' => 'sometimes|in:all,purchase_orders,goods_receipts,payments',
        ]);

        $fromDate = $request->from_date ? \Carbon\Carbon::parse($request->from_date) : null;
        $toDate = $request->to_date ? \Carbon\Carbon::parse($request->to_date) : null;
        $type = $request->get('type', 'all');

        $history = [];

        // Get Purchase Orders
        if ($type === 'all' || $type === 'purchase_orders') {
            $poQuery = $supplier->purchaseOrders()->with(['createdBy', 'items']);
            if ($fromDate) {
                $poQuery->where('order_date', '>=', $fromDate);
            }
            if ($toDate) {
                $poQuery->where('order_date', '<=', $toDate);
            }

            $purchaseOrders = $poQuery->orderBy('order_date', 'desc')->get()->map(function ($po) {
                return [
                    'id' => $po->id,
                    'type' => 'purchase_order',
                    'date' => $po->order_date->format('Y-m-d'),
                    'reference' => $po->order_number,
                    'status' => $po->status,
                    'amount' => (float) $po->total_amount,
                    'received_amount' => (float) $po->received_amount,
                    'items_count' => $po->items->count(),
                    'created_by' => $po->createdBy?->name,
                    'notes' => $po->notes,
                ];
            });
            $history = array_merge($history, $purchaseOrders->toArray());
        }

        // Get Goods Receipts
        if ($type === 'all' || $type === 'goods_receipts') {
            $grQuery = $supplier->goodsReceipts()->with(['receivedBy', 'items', 'purchaseOrder']);
            if ($fromDate) {
                $grQuery->where('receipt_date', '>=', $fromDate);
            }
            if ($toDate) {
                $grQuery->where('receipt_date', '<=', $toDate);
            }

            $goodsReceipts = $grQuery->orderBy('receipt_date', 'desc')->get()->map(function ($gr) {
                return [
                    'id' => $gr->id,
                    'type' => 'goods_receipt',
                    'date' => $gr->receipt_date->format('Y-m-d'),
                    'reference' => $gr->receipt_number,
                    'status' => $gr->status,
                    'amount' => (float) $gr->total_amount,
                    'po_reference' => $gr->purchaseOrder?->order_number,
                    'items_count' => $gr->items->count(),
                    'received_by' => $gr->receivedBy?->name,
                    'notes' => $gr->notes,
                ];
            });
            $history = array_merge($history, $goodsReceipts->toArray());
        }

        // Get Payments
        if ($type === 'all' || $type === 'payments') {
            $paymentQuery = $supplier->payments()->with(['recordedBy']);
            if ($fromDate) {
                $paymentQuery->where('payment_date', '>=', $fromDate);
            }
            if ($toDate) {
                $paymentQuery->where('payment_date', '<=', $toDate);
            }

            $payments = $paymentQuery->orderBy('payment_date', 'desc')->get()->map(function ($payment) {
                return [
                    'id' => $payment->id,
                    'type' => 'payment',
                    'date' => $payment->payment_date->format('Y-m-d'),
                    'reference' => $payment->payment_number ?? 'PAY-'.substr($payment->id, 0, 8),
                    'status' => 'completed',
                    'amount' => (float) $payment->amount,
                    'payment_method' => $payment->payment_method,
                    'recorded_by' => $payment->recordedBy?->name,
                    'notes' => $payment->notes,
                ];
            });
            $history = array_merge($history, $payments->toArray());
        }

        // Sort by date descending
        usort($history, function ($a, $b) {
            return strtotime($b['date']) - strtotime($a['date']);
        });

        // Calculate summary
        $summary = [
            'total_orders' => $supplier->purchaseOrders()->count(),
            'total_receipts' => $supplier->goodsReceipts()->count(),
            'total_payments' => $supplier->payments()->count(),
            'total_ordered_amount' => (float) $supplier->purchaseOrders()->sum('total_amount'),
            'total_received_amount' => (float) $supplier->goodsReceipts()->sum('total_amount'),
            'total_paid_amount' => (float) $supplier->payments()->sum('amount'),
            'current_balance' => (float) $supplier->current_balance,
        ];

        return $this->successResponse([
            'supplier' => [
                'id' => $supplier->id,
                'name' => $supplier->name,
                'supplier_code' => $supplier->supplier_code,
            ],
            'summary' => $summary,
            'history' => $history,
        ]);
    }

    /**
     * Search suppliers
     */
    public function search(Request $request): JsonResponse
    {
        $request->validate([
            'query' => 'required|string|min:2|max:255',
        ]);

        $branchId = $this->getBranchId($request);
        $query = $request->input('query');

        $suppliers = Supplier::where('branch_id', $branchId)
            ->where('is_active', true)
            ->where(function ($q) use ($query) {
                $q->where('name', 'like', "%{$query}%")
                    ->orWhere('supplier_code', 'like', "%{$query}%")
                    ->orWhere('phone', 'like', "%{$query}%");
            })
            ->select(['id', 'name', 'supplier_code', 'phone', 'supplier_type'])
            ->limit(10)
            ->get();

        return $this->successResponse($suppliers);
    }
}
