<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Traits\ApiResponse;
use App\Http\Resources\CounterSaleResource;
use App\Models\CounterSale;
use App\Services\Sales\POSService;
use App\Traits\ValidateBranchContext;
use Illuminate\Http\Request;
use Illuminate\Http\JsonResponse;

/**
 * POSController - Point of Sale / Counter Sales management
 * 
 * Handles immediate walk-in customer sales at branch counter.
 * Integrated with inventory tracking and customer ledger.
 * 
 * Features:
 * - Multi-item sales processing
 * - Real-time inventory reduction
 * - Customer prepaid balance utilization
 * - Multiple payment methods (cash, UPI, card, cheque, bank transfer)
 * - Daily sales summary and reporting
 * 
 * Authorization: Counter staff can create sales, managers can void.
 * Multi-Tenancy: Branch-scoped, portal owner context supported.
 * 
 * @package App\Http\Controllers\Api
 * @see App\Models\CounterSale
 * @see App\Services\Sales\POSService
 * @see App\Policies\CounterSalePolicy
 */
class POSController extends Controller
{
    use ApiResponse, ValidateBranchContext;
    public function __construct(
        private POSService $posService
    ) {}

    /**
     * Get branch ID based on user role and context
     */
    private function getBranchId(Request $request): string
    {
        $user = $request->user();
        
        // For portal owners and business owners, use selected branch context or explicit param
        if ($user->hasRole('portal_owner') || $user->hasRole('business_owner')) {
            $branchId = $request->attributes->get('portal_branch_context');
            if ($branchId) {
                return $branchId;
            }
            $paramBranch = $request->input('branch_id');
            if ($paramBranch) {
                return $paramBranch;
            }
            abort(400, 'Branch context required for this operation');
        }
        
        // For regular staff, use their assigned branch
        return $user->branch_id;
    }

    /**
     * Display a listing of counter sales
     */
    public function index(Request $request): JsonResponse
    {
        $user = $request->user();
        $businessId = $request->attributes->get('portal_business_context');
        $branchId = $request->attributes->get('portal_branch_context');
        
        // POS operations are branch-specific - require branch selection
        if (($user->hasRole('portal_owner') || $user->hasRole('business_owner')) && !$branchId) {
            return $this->getContextWarning($request, $businessId);
        }
        
        $request->validate([
            'date' => 'sometimes|date',
            'customer_id' => 'sometimes|uuid|exists:customers,id',
            'payment_status' => 'sometimes|in:paid,pending',
            'payment_method' => 'sometimes|in:cash,upi,card,cheque,bank_transfer',
            'per_page' => 'sometimes|integer|min:1|max:100',
        ]);

        $branchId = $this->getBranchId($request);
        $query = CounterSale::query()
            ->with(['customer', 'items.productVariant', 'createdBy']);

        // Filter by branch
        $query->where('branch_id', $branchId);

        // Apply filters
        if ($request->has('date')) {
            $query->where('sale_date', $request->date);
        } else {
            // Default to today's sales
            $query->where('sale_date', now()->toDateString());
        }

        if ($request->has('customer_id')) {
            $query->where('customer_id', $request->customer_id);
        }

        if ($request->has('payment_status')) {
            $query->where('payment_status', $request->payment_status);
        }

        if ($request->has('payment_method')) {
            $query->where('payment_method', $request->payment_method);
        }

        $sales = $query->orderBy('created_at', 'desc')
                      ->paginate($request->get('per_page', 20));

        return $this->successResponse(
            CounterSaleResource::collection($sales)->response()->getData(true),
            'Counter sales retrieved successfully'
        );
    }

    /**
     * Get context warning for POS
     * 
     * POS operations are branch-specific and require branch selection.
     * Returns available branches for selection.
     * 
     * @param Request $request
     * @param string|null $businessId Optional business filter
     * @return JsonResponse
     */
    private function getContextWarning(Request $request, ?string $businessId = null): JsonResponse
    {
        // Get available branches
        $query = \DB::table('branches as b')
            ->join('businesses as bus', 'b.business_id', '=', 'bus.id')
            ->select('b.id', 'b.name', 'b.code', 'bus.business_name', 'bus.id as business_id');
        
        if ($businessId) {
            $query->whereRaw('bus.id::text = ?', [$businessId]);
        }
        
        $branches = $query->orderBy('bus.business_name')->orderBy('b.name')->get();
        
        return $this->successResponse([
            'mode' => 'context_required',
            'message' => 'POS operations are branch-specific. Please select a branch to process sales.',
            'requires' => 'branch_selection',
            'reason' => 'Counter sales are processed at specific branch locations. Inventory and cash handling must be tracked per location.',
            'available_branches' => $branches
        ], 'Branch selection required', 200);
    }

    /**
     * Process a new counter sale
     */
    public function store(Request $request): JsonResponse
    {
        // Validate branch context is set
        $this->validateBranchContextRequired($request);
        
        // Authorize - check if user can create counter sales
        $this->authorize('create', CounterSale::class);
        
        $user = $request->user();
        $branchId = $this->getBranchId($request);

        $request->validate([
            'customer_id' => 'nullable|uuid|exists:customers,id',
            'items' => 'required|array|min:1',
            'items.*.product_variant_id' => 'required|uuid|exists:product_variants,id',
            'items.*.quantity' => 'required|numeric|min:0.001',
            'items.*.unit_price' => 'required|numeric|min:0.01',
            'payment_method' => 'nullable|in:cash,upi,card,cheque,bank_transfer',
            'use_prepaid_balance' => 'sometimes|boolean',
            'prepaid_amount' => 'sometimes|numeric|min:0',
        ]);

        try {
            // Transform items to use package_quantity (POSService expects this field)
            $items = collect($request->items)->map(function ($item) {
                return [
                    'product_variant_id' => $item['product_variant_id'],
                    'package_quantity' => (int) $item['quantity'], // Transform quantity to package_quantity
                    'unit_price' => $item['unit_price'],
                ];
            })->toArray();

            $saleData = [
                'business_id' => $user->business_id,
                'branch_id' => $branchId,
                'customer_id' => $request->customer_id,
                'items' => $items,
                'payment_method' => $request->input('payment_method'),
                'payment_status' => 'paid',
                'use_prepaid_balance' => $request->boolean('use_prepaid_balance', false),
                'prepaid_amount' => $request->input('prepaid_amount', 0),
                'created_by' => $user->id,
            ];

            $result = $this->posService->processCounterSale($saleData);

            return $this->createdResponse(
                $result,
                'Sale processed successfully'
            );

        } catch (\Exception $e) {
            return $this->errorResponse(
                'Failed to process sale: ' . $e->getMessage(),
                400
            );
        }
    }

    /**
     * Display the specified counter sale
     */
    public function show(string $id): JsonResponse
    {
        try {
            $saleDetails = $this->posService->getSaleDetails($id);

            return $this->successResponse(
                $saleDetails,
                'Sale details retrieved successfully'
            );

        } catch (\Exception $e) {
            return $this->notFoundResponse('Sale not found');
        }
    }

    /**
     * Check customer by phone number
     */
    public function checkCustomer(Request $request): JsonResponse
    {
        $request->validate([
            'phone' => 'required|string|max:20',
        ]);

        $branchId = $this->getBranchId($request);
        $result = $this->posService->checkCustomerByPhone(
            $request->phone, 
            $branchId
        );

        return $this->successResponse($result, 'Customer checked successfully');
    }

    /**
     * Get daily sales summary
     */
    public function dailySummary(Request $request): JsonResponse
    {
        $request->validate([
            'date' => 'sometimes|date',
        ]);

        $branchId = $this->getBranchId($request);
        $date = $request->get('date', now()->toDateString());

        $summary = $this->posService->getDailySalesSummary($branchId, $date);

        return $this->successResponse([
            'date' => $date,
            'branch_id' => $branchId,
            'summary' => $summary,
        ], 'Daily summary retrieved successfully');
    }

    /**
     * Search sales by customer
     */
    public function search(Request $request): JsonResponse
    {
        $request->validate([
            'q' => 'required|string|min:2|max:50',
            'limit' => 'sometimes|integer|min:1|max:50',
        ]);

        $branchId = $this->getBranchId($request);
        $searchTerm = $request->q;
        $limit = $request->get('limit', 20);

        $sales = $this->posService->searchSales($branchId, $searchTerm, $limit);

        return $this->successResponse($sales, 'Sales search results retrieved');
    }

    /**
     * Get receipt data for printing
     */
    public function receipt(string $id): JsonResponse
    {
        try {
            $saleDetails = $this->posService->getSaleDetails($id);

            return $this->successResponse(
                $saleDetails['receipt_data'],
                'Receipt data retrieved successfully'
            );

        } catch (\Exception $e) {
            return $this->notFoundResponse('Sale not found');
        }
    }

    /**
     * Get sales analytics for a date range
     */
    public function analytics(Request $request): JsonResponse
    {
        $request->validate([
            'from_date' => 'required|date',
            'to_date' => 'required|date|after_or_equal:from_date',
        ]);

        $branchId = $this->getBranchId($request);
        $fromDate = $request->from_date;
        $toDate = $request->to_date;

        $analytics = CounterSale::where('branch_id', $branchId)
            ->whereBetween('sale_date', [$fromDate, $toDate])
            ->selectRaw('
                DATE(sale_date) as date,
                payment_method,
                payment_status,
                COUNT(*) as total_sales,
                SUM(total_amount) as total_amount
            ')
            ->groupBy(['date', 'payment_method', 'payment_status'])
            ->orderBy('date', 'desc')
            ->get();

        $summary = [
            'period' => ['from' => $fromDate, 'to' => $toDate],
            'total_sales' => $analytics->sum('total_sales'),
            'total_amount' => $analytics->sum('total_amount'),
            'daily_breakdown' => $analytics->groupBy('date'),
            'payment_method_breakdown' => $analytics->groupBy('payment_method'),
        ];

        return $this->successResponse($summary, 'Analytics retrieved successfully');
    }
}
