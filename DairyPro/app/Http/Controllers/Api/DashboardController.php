<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Traits\ApiResponse;
use App\Models\Business;
use App\Models\Branch;
use App\Models\Customer;
use App\Models\ProductVariant;
use App\Models\Subscription;
use App\Models\Delivery;
use App\Models\Invoice;
use Illuminate\Http\Request;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\DB;

/**
 * DashboardController - Platform and business statistics
 * 
 * Provides aggregated metrics for dashboard display across different modes.
 * Supports Portal Mode (platform-wide), Business Mode, and Branch Mode.
 * 
 * @package App\Http\Controllers\Api
 */
class DashboardController extends Controller
{
    use ApiResponse;

    /**
     * Get dashboard statistics
     * 
     * Returns statistics based on user role and selected context:
     * - Portal Owner (no context): Platform-wide statistics
     * - Portal/Business Owner (business context): Business statistics
     * - Any user (branch context): Branch statistics
     * 
     * @param Request $request
     * @return JsonResponse
     */
    public function statistics(Request $request): JsonResponse
    {
        $user = $request->user();
        $businessId = $request->attributes->get('portal_business_context');
        $branchId = $request->attributes->get('portal_branch_context');
        
        // Portal Mode: Platform-wide statistics
        if ($user->hasRole('portal_owner') && !$businessId) {
            return $this->getPortalDashboard($request);
        }
        
        // Business Mode: Business-wide statistics
        if (($user->hasRole('portal_owner') || $user->hasRole('business_owner')) 
            && $businessId && !$branchId) {
            return $this->getBusinessDashboard($request, $businessId);
        }
        
        // Branch Mode: Branch-specific statistics
        $branchId = $branchId ?? $user->branch_id;
        return $this->getBranchDashboard($request, $branchId);
    }

    /**
     * Get portal-level dashboard (platform-wide)
     * 
     * @param Request $request
     * @return JsonResponse
     */
    private function getPortalDashboard(Request $request): JsonResponse
    {
        // Portal-level dashboard - bypass multi-tenancy scopes for platform-wide statistics
        $stats = [
            'scope' => 'portal',
            'total_businesses' => Business::count(),
            'total_branches' => Branch::withoutGlobalScopes()->count(),
            'total_customers' => Customer::withoutGlobalScopes()->count(),
            'active_customers' => Customer::withoutGlobalScopes()->where('is_active', true)->count(),
            'total_products' => ProductVariant::withoutGlobalScopes()->count(),
            'active_subscriptions' => Subscription::withoutGlobalScopes()->where('is_active', true)->count(),
            'today_deliveries' => Delivery::withoutGlobalScopes()->whereDate('delivery_date', today())->count(),
            'pending_deliveries' => Delivery::withoutGlobalScopes()->where('status', 'pending')->count(),
            'monthly_revenue' => Invoice::withoutGlobalScopes()
                                      ->whereMonth('created_at', now()->month)
                                      ->whereYear('created_at', now()->year)
                                      ->sum('total_amount'),
            'outstanding_amount' => Customer::withoutGlobalScopes()->sum('current_balance'),
        ];

        // Business breakdown
        $stats['business_breakdown'] = $this->getBusinessBreakdown();

        return $this->successResponse($stats, 'Portal dashboard statistics');
    }

    /**
     * Get business-level dashboard
     * 
     * @param Request $request
     * @param string $businessId
     * @return JsonResponse
     */
    private function getBusinessDashboard(Request $request, string $businessId): JsonResponse
    {
        $business = Business::find($businessId);
        $branches = Branch::where('business_id', $businessId)->pluck('id');

        // Get aggregated delivery stats
        $todayDeliveries = Delivery::whereIn('branch_id', $branches)
                                    ->whereDate('delivery_date', today());
        $todayDeliveredCount = (clone $todayDeliveries)->where('status', 'delivered')->count();
        $todayPendingCount = (clone $todayDeliveries)->where('status', 'pending')->count();
        $todayDeliveryAmount = (clone $todayDeliveries)->sum('total_amount');

        // Get aggregated counter sales (POS) stats
        $counterSalesAmount = DB::table('counter_sales')
                                ->whereIn('branch_id', $branches)
                                ->whereDate('sale_date', today())
                                ->sum('total_amount');
        $counterSalesCount = DB::table('counter_sales')
                                ->whereIn('branch_id', $branches)
                                ->whereDate('sale_date', today())
                                ->count();

        // Get inventory alerts (aggregated across all branches in business)
        $inventoryAlerts = DB::table('inventory as i')
            ->join('product_variants as pv', 'i.product_variant_id', '=', 'pv.id')
            ->whereIn('i.branch_id', $branches)
            ->whereNotNull('pv.reorder_level')
            ->select([
                DB::raw('CASE 
                    WHEN i.package_count = 0 THEN \'critical\'
                    WHEN i.package_count <= (pv.reorder_level * 0.5) THEN \'critical\'
                    WHEN i.package_count <= pv.reorder_level THEN \'warning\'
                    ELSE \'ok\'
                END as alert_level')
            ])
            ->get();
        
        $criticalAlerts = $inventoryAlerts->where('alert_level', 'critical')->count();
        $warningAlerts = $inventoryAlerts->where('alert_level', 'warning')->count();

        $stats = [
            'scope' => 'business',
            'business_id' => $businessId,
            'business_name' => $business->business_name ?? 'Unknown',
            'today_deliveries' => [
                'total' => $todayDeliveries->count(),
                'pending' => $todayPendingCount,
                'delivered' => $todayDeliveredCount,
                'amount' => $todayDeliveryAmount ?? 0,
            ],
            'sales_today' => [
                'counter_sales' => $counterSalesCount,
                'amount' => $counterSalesAmount ?? 0,
            ],
            'inventory_alerts' => [
                'critical' => $criticalAlerts,
                'warning' => $warningAlerts,
                'total' => $criticalAlerts + $warningAlerts,
            ],
            'customers' => [
                'total' => Customer::whereIn('branch_id', $branches)->count(),
                'active_subscriptions' => Subscription::whereIn('branch_id', $branches)
                                                      ->where('is_active', true)->count(),
                'outstanding_balance' => Customer::whereIn('branch_id', $branches)->sum('current_balance') ?? 0,
            ],
        ];

        // Branch breakdown
        $stats['branch_breakdown'] = $this->getBranchBreakdown($branches);

        return $this->successResponse($stats, 'Business dashboard statistics');
    }

    /**
     * Get branch-level dashboard
     * 
     * @param Request $request
     * @param string $branchId
     * @return JsonResponse
     */
    private function getBranchDashboard(Request $request, string $branchId): JsonResponse
    {
        $branch = Branch::with('business')->find($branchId);

        // Get delivery stats
        $todayDeliveries = Delivery::where('branch_id', $branchId)
                                    ->whereDate('delivery_date', today());
        $todayDeliveredCount = (clone $todayDeliveries)->where('status', 'delivered')->count();
        $todayPendingCount = (clone $todayDeliveries)->where('status', 'pending')->count();
        $todayDeliveryAmount = (clone $todayDeliveries)->sum('total_amount');

        // Get counter sales (POS) stats
        $counterSalesAmount = DB::table('counter_sales')
                                ->where('branch_id', $branchId)
                                ->whereDate('sale_date', today())
                                ->sum('total_amount');

        // Get inventory alerts based on reorder_level
        $inventoryAlerts = DB::table('inventory as i')
            ->join('product_variants as pv', 'i.product_variant_id', '=', 'pv.id')
            ->where('i.branch_id', $branchId)
            ->whereNotNull('pv.reorder_level')
            ->select([
                'pv.reorder_level',
                'i.package_count',
                DB::raw('CASE 
                    WHEN i.package_count = 0 THEN \'critical\'
                    WHEN i.package_count <= (pv.reorder_level * 0.5) THEN \'critical\'
                    WHEN i.package_count <= pv.reorder_level THEN \'warning\'
                    ELSE \'ok\'
                END as alert_level')
            ])
            ->get();
        
        $criticalAlerts = $inventoryAlerts->where('alert_level', 'critical')->count();
        $warningAlerts = $inventoryAlerts->where('alert_level', 'warning')->count();

        $stats = [
            'scope' => 'branch',
            'branch_id' => $branchId,
            'branch_name' => $branch->name ?? 'Unknown',
            'business_name' => $branch->business->business_name ?? 'Unknown',
            'today_deliveries' => [
                'total' => $todayDeliveries->count(),
                'pending' => $todayPendingCount,
                'delivered' => $todayDeliveredCount,
                'amount' => $todayDeliveryAmount ?? 0,
            ],
            'sales_today' => [
                'counter_sales' => DB::table('counter_sales')
                                     ->where('branch_id', $branchId)
                                     ->whereDate('sale_date', today())
                                     ->count(),
                'amount' => $counterSalesAmount ?? 0,
            ],
            'inventory_alerts' => [
                'critical' => $criticalAlerts,
                'warning' => $warningAlerts,
                'total' => $criticalAlerts + $warningAlerts,
            ],
            'customers' => [
                'total' => Customer::where('branch_id', $branchId)->count(),
                'active_subscriptions' => Subscription::where('branch_id', $branchId)
                                                      ->where('is_active', true)->count(),
                'outstanding_balance' => Customer::where('branch_id', $branchId)->sum('current_balance') ?? 0,
            ],
            'delivery_completion_rate' => $this->getDeliveryCompletionRate($branchId),
            'top_products' => $this->getTopProducts($branchId, 5),
        ];

        return $this->successResponse($stats, 'Branch dashboard statistics');
    }

    /**
     * Get business breakdown for portal dashboard
     * 
     * @return array
     */
    private function getBusinessBreakdown(): array
    {
        return DB::table('businesses as bus')
            ->leftJoin('branches as b', 'bus.id', '=', 'b.business_id')
            ->leftJoin('customers as c', 'b.id', '=', 'c.branch_id')
            ->leftJoin('invoices as i', function($join) {
                $join->on('b.id', '=', 'i.branch_id')
                     ->whereMonth('i.created_at', now()->month)
                     ->whereYear('i.created_at', now()->year);
            })
            ->select([
                'bus.id as business_id',
                'bus.business_name',
                DB::raw('COUNT(DISTINCT b.id) as total_branches'),
                DB::raw('COUNT(DISTINCT c.id) as total_customers'),
                DB::raw('SUM(i.total_amount) as monthly_revenue'),
            ])
            ->groupBy('bus.id', 'bus.business_name')
            ->orderBy('bus.business_name')
            ->get()
            ->toArray();
    }

    /**
     * Get branch breakdown for business dashboard
     * 
     * @param \Illuminate\Support\Collection $branchIds
     * @return array
     */
    private function getBranchBreakdown($branchIds): array
    {
        return DB::table('branches as b')
            ->leftJoin('customers as c', 'b.id', '=', 'c.branch_id')
            ->leftJoin('subscriptions as s', function($join) {
                $join->on('b.id', '=', 's.branch_id')
                     ->where('s.is_active', true);
            })
            ->leftJoin('invoices as i', function($join) {
                $join->on('b.id', '=', 'i.branch_id')
                     ->whereMonth('i.created_at', now()->month)
                     ->whereYear('i.created_at', now()->year);
            })
            ->whereIn('b.id', $branchIds)
            ->select([
                'b.id as branch_id',
                'b.name as branch_name',
                'b.code as branch_code',
                DB::raw('COUNT(DISTINCT c.id) as total_customers'),
                DB::raw('COUNT(DISTINCT s.id) as active_subscriptions'),
                DB::raw('SUM(i.total_amount) as monthly_revenue'),
            ])
            ->groupBy('b.id', 'b.name', 'b.code')
            ->orderBy('b.name')
            ->get()
            ->toArray();
    }

    /**
     * Calculate delivery completion rate for a branch
     * 
     * @param string $branchId
     * @return float
     */
    private function getDeliveryCompletionRate(string $branchId): float
    {
        $total = Delivery::where('branch_id', $branchId)
                        ->whereMonth('delivery_date', now()->month)
                        ->count();

        if ($total === 0) {
            return 0.0;
        }

        $completed = Delivery::where('branch_id', $branchId)
                            ->whereMonth('delivery_date', now()->month)
                            ->where('status', 'delivered')
                            ->count();

        return round(($completed / $total) * 100, 2);
    }

    /**
     * Get top selling products for a branch
     * 
     * @param string $branchId
     * @param int $limit
     * @return array
     */
    private function getTopProducts(string $branchId, int $limit = 5): array
    {
        return DB::table('deliveries as d')
            ->join('product_variants as p', 'd.product_variant_id', '=', 'p.id')
            ->where('d.branch_id', $branchId)
            ->where('d.status', 'delivered')
            ->whereMonth('d.delivery_date', now()->month)
            ->select([
                'p.id',
                'p.name',
                'p.sku',
                DB::raw('SUM(d.package_quantity) as total_sold'),
            ])
            ->groupBy('p.id', 'p.name', 'p.sku')
            ->orderByDesc('total_sold')
            ->limit($limit)
            ->get()
            ->toArray();
    }
}
