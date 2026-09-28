<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Traits\ApiResponse;
use App\Models\Inventory;
use App\Services\Inventory\StockMovementService;
use Illuminate\Http\Request;
use Illuminate\Http\JsonResponse;

/**
 * InventoryController - Stock level tracking and movement management
 * 
 * Manages real-time inventory with automated alerts and movement history.
 * Integrates with delivery and sales for automatic stock reduction.
 * 
 * Features: Stock viewing, additions, adjustments, movement history, next-day alerts.
 * Authorization: Managers control inventory, accountants view-only.
 * Multi-Tenancy: Branch-scoped inventory tracking.
 * 
 * @package App\Http\Controllers\Api
 * @see App\Services\Inventory\StockMovementService
 * @see App\Policies\InventoryPolicy
 */
class InventoryController extends Controller
{
    use ApiResponse;

    public function __construct(
        private StockMovementService $stockService
    ) {}

    /**
     * Get branch ID based on user role and context
     */
    private function getBranchId(Request $request): string
    {
        $user = $request->user();
        
        // For portal owners and business owners, use selected branch context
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
     * Display current stock levels
     */
    public function index(Request $request): JsonResponse
    {
        // Authorize - check if user can view inventory
        $this->authorize('viewAny', Inventory::class);
        
        $user = $request->user();
        $businessId = $request->attributes->get('portal_business_context');
        $branchId = $request->attributes->get('portal_branch_context');
        
        // Inventory is branch-specific - require branch selection
        if (($user->hasRole('portal_owner') || $user->hasRole('business_owner')) && !$branchId) {
            return $this->getContextWarning($request, $businessId);
        }
        
        $request->validate([
            'product_variant_id' => 'sometimes|uuid|exists:product_variants,id',
            'status' => 'sometimes|in:out_of_stock,low,medium,high',
        ]);

        $branchId = $this->getBranchId($request);
        $stockLevels = $this->stockService->getCurrentStockLevels($branchId);

        // Apply filters
        if ($request->has('product_variant_id')) {
            $stockLevels = array_filter($stockLevels, function ($item) use ($request) {
                return $item['product_variant_id'] === $request->product_variant_id;
            });
        }

        if ($request->has('status')) {
            $branchIdForFilter = $this->getBranchId($request);
            $stockLevels = array_filter($stockLevels, function ($item) use ($branchIdForFilter) {
                $inventory = Inventory::where('product_variant_id', $item['product_variant_id'])
                                   ->where('branch_id', $branchIdForFilter)
                                   ->first();
                return $inventory && $inventory->getStockStatus() === $request->status;
            });
        }

        return $this->successResponse(array_values($stockLevels));
    }

    /**
     * Get context warning for inventory
     * 
     * Inventory is branch-specific and cannot be aggregated.
     * Returns available branches for selection.
     * 
     * @param Request $request
     * @param string|null $businessId Optional business filter
     * @return JsonResponse
     */
    private function getContextWarning(Request $request, ?string $businessId = null): JsonResponse
    {
        try {
            // Get available branches
            $query = \DB::table('branches as b')
                ->join('businesses as bus', 'b.business_id', '=', 'bus.id')
                ->select('b.id', 'b.name', 'b.code', 'bus.business_name', 'bus.id as business_id')
                ->whereNull('b.deleted_at')
                ->where('b.is_active', true)
                ->where('bus.is_active', true);
            
            if ($businessId) {
                $query->where('bus.id', $businessId);
            }
            
            $branches = $query->orderBy('bus.business_name')->orderBy('b.name')->get();
            
            return $this->successResponse([
                'mode' => 'context_required',
                'message' => 'Inventory is branch-specific. Please select a branch to view inventory.',
                'requires' => 'branch_selection',
                'reason' => 'Inventory levels are tracked separately at each location to ensure accuracy. Aggregating inventory across branches would not provide meaningful data.',
                'available_branches' => $branches
            ], 'Branch selection required', 200);
        } catch (\Exception $e) {
            \Log::error('Inventory context warning error: ' . $e->getMessage());
            
            return $this->errorResponse(
                'Failed to generate context warning',
                500,
                ['error' => $e->getMessage()]
            );
        }
    }

    /**
     * Add stock (purchase, adjustment)
     */
    public function addStock(Request $request): JsonResponse
    {
        // Authorize - check if user can modify inventory
        $this->authorize('create', Inventory::class);
        
        $request->validate([
            'product_variant_id' => 'required|uuid|exists:product_variants,id',
            'quantity' => 'required|numeric|min:0.001',
            'movement_type' => 'required|in:purchase,adjustment',
            'reason' => 'required|string|max:255',
            'reference_number' => 'nullable|string|max:100',
        ]);

        $user = $request->user();
        $branchId = $this->getBranchId($request);

        try {
            $this->stockService->addStock(
                $branchId,
                $request->product_variant_id,
                (int) $request->quantity,  // Cast to int for package-based tracking
                $request->movement_type,
                $request->reason,
                'manual_entry',
                $request->reference_number,
                $user->id
            );

            return $this->successResponse(null, 'Stock added successfully');

        } catch (\Exception $e) {
            return $this->errorResponse(
                'Failed to add stock: ' . $e->getMessage(),
                400
            );
        }
    }

    /**
     * Adjust stock (positive or negative)
     */
    public function adjustStock(Request $request): JsonResponse
    {
        // Authorize - check if user can adjust inventory
        $this->authorize('update', Inventory::class);
        
        $request->validate([
            'product_variant_id' => 'required|uuid|exists:product_variants,id',
            'adjustment_quantity' => 'required|numeric|not_in:0',
            'reason' => 'required|string|max:255',
        ]);

        $user = $request->user();
        $branchId = $this->getBranchId($request);

        try {
            $this->stockService->adjustStock(
                $branchId,
                $request->product_variant_id,
                (int) $request->adjustment_quantity,  // Cast to int for package-based tracking
                $request->reason,
                $user->id
            );

            $action = $request->adjustment_quantity > 0 ? 'increased' : 'decreased';
            $amount = abs($request->adjustment_quantity);

            return $this->successResponse(null, "Stock {$action} by {$amount} packages");

        } catch (\Exception $e) {
            return $this->errorResponse(
                'Failed to adjust stock: ' . $e->getMessage(),
                400
            );
        }
    }

    /**
     * Get stock movement history
     */
    public function movements(Request $request): JsonResponse
    {
        $request->validate([
            'product_variant_id' => 'sometimes|uuid|exists:product_variants,id',
            'days' => 'sometimes|integer|min:1|max:365',
        ]);

        $branchId = $this->getBranchId($request);
        $productVariantId = $request->get('product_variant_id');
        $days = $request->get('days', 30);

        $movements = $this->stockService->getMovementHistory(
            $branchId,
            $productVariantId,
            $days
        );

        return $this->successResponse([
            'period_days' => $days,
            'movements' => $movements,
        ]);
    }

    /**
     * Get inventory alerts
     * 
     * Returns detailed list of products with low or critical stock levels
     * based on their reorder_level threshold.
     * 
     * Alert Levels:
     * - critical: stock = 0 OR stock <= (reorder_level * 0.5)
     * - warning: stock <= reorder_level
     * - ok: stock > reorder_level
     * 
     * @param Request $request
     * @return JsonResponse
     */
    public function alerts(Request $request): JsonResponse
    {
        $this->authorize('viewAny', Inventory::class);

        $branchId = $this->getBranchId($request);

        $alerts = \DB::table('inventory as i')
            ->join('product_variants as pv', 'i.product_variant_id', '=', 'pv.id')
            ->leftJoin('subcategories as sc', 'pv.subcategory_id', '=', 'sc.id')
            ->leftJoin('categories as c', 'sc.category_id', '=', 'c.id')
            ->where('i.branch_id', $branchId)
            ->whereNotNull('pv.reorder_level')
            ->select([
                'i.id as inventory_id',
                'pv.id as product_variant_id',
                'pv.name as product_name',
                'pv.sku',
                'c.name as category_name',
                'sc.name as subcategory_name',
                'i.package_count as current_stock',
                'pv.reorder_level',
                'pv.content_quantity',
                'pv.content_unit',
                \DB::raw('CASE 
                    WHEN i.package_count = 0 THEN \'critical\'
                    WHEN i.package_count <= (pv.reorder_level * 0.5) THEN \'critical\'
                    WHEN i.package_count <= pv.reorder_level THEN \'warning\'
                    ELSE \'ok\'
                END as alert_level')
            ])
            ->get();

        // Filter out 'ok' items and only show alerts
        $filteredAlerts = $alerts->filter(function ($alert) {
            return $alert->alert_level !== 'ok';
        })->values();

        return $this->successResponse([
            'branch_id' => $branchId,
            'total_alerts' => $filteredAlerts->count(),
            'critical_count' => $filteredAlerts->where('alert_level', 'critical')->count(),
            'warning_count' => $filteredAlerts->where('alert_level', 'warning')->count(),
            'alerts' => $filteredAlerts,
        ], 'Inventory alerts retrieved successfully');
    }

    /**
     * Get inventory dashboard data
     */
    public function dashboard(Request $request): JsonResponse
    {
        $branchId = $this->getBranchId($request);
        
        // Get current stock levels
        $stockLevels = $this->stockService->getCurrentStockLevels($branchId);
        
        // Get alerts
        $alerts = $this->stockService->checkNextDayAlert($branchId);
        
        // Calculate summary statistics
        $totalProducts = count($stockLevels);
        $outOfStock = 0;
        $lowStock = 0;
        $totalValue = 0;

        foreach ($stockLevels as $stock) {
            $inventory = Inventory::where('product_variant_id', $stock['product_variant_id'])
                               ->where('branch_id', $branchId)
                               ->first();
            
            if ($inventory) {
                $status = $inventory->getStockStatus();
                if ($status === 'out_of_stock') $outOfStock++;
                if ($status === 'low') $lowStock++;
            }
        }

        // Get recent movements (last 7 days)
        $recentMovements = $this->stockService->getMovementHistory($branchId, null, 7);

        return $this->successResponse([
            'summary' => [
                'total_products' => $totalProducts,
                'out_of_stock' => $outOfStock,
                'low_stock' => $lowStock,
                'alerts_count' => count($alerts),
            ],
            'alerts' => $alerts,
            'recent_movements' => array_slice($recentMovements, 0, 10),
            'stock_status_breakdown' => [
                'out_of_stock' => $outOfStock,
                'low' => $lowStock,
                'medium' => 0, // Calculate if needed
                'high' => $totalProducts - $outOfStock - $lowStock,
            ],
        ]);
    }

    /**
     * Get stock report for a date range
     */
    public function report(Request $request): JsonResponse
    {
        $request->validate([
            'from_date' => 'required|date',
            'to_date' => 'required|date|after_or_equal:from_date',
            'product_variant_id' => 'sometimes|uuid|exists:product_variants,id',
        ]);

        $branchId = $this->getBranchId($request);
        $fromDate = $request->from_date;
        $toDate = $request->to_date;
        $productVariantId = $request->get('product_variant_id');

        // Calculate days between dates
        $days = \Carbon\Carbon::parse($fromDate)->diffInDays(\Carbon\Carbon::parse($toDate)) + 1;

        $movements = $this->stockService->getMovementHistory(
            $branchId,
            $productVariantId,
            $days
        );

        // Filter movements by date range
        $filteredMovements = array_filter($movements, function ($movement) use ($fromDate, $toDate) {
            $movementDate = \Carbon\Carbon::parse($movement['created_at'])->toDateString();
            return $movementDate >= $fromDate && $movementDate <= $toDate;
        });

        // Calculate summary
        $inward = array_sum(array_map(function ($m) {
            return $m['quantity'] > 0 ? $m['quantity'] : 0;
        }, $filteredMovements));

        $outward = array_sum(array_map(function ($m) {
            return $m['quantity'] < 0 ? abs($m['quantity']) : 0;
        }, $filteredMovements));

        return $this->successResponse([
            'period' => ['from' => $fromDate, 'to' => $toDate],
            'summary' => [
                'total_inward' => $inward,
                'total_outward' => $outward,
                'net_movement' => $inward - $outward,
                'total_transactions' => count($filteredMovements),
            ],
            'movements' => array_values($filteredMovements),
        ]);
    }
}
