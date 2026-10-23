<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Traits\ApiResponse;
use App\Models\CounterSale;
use App\Models\Customer;
use App\Models\CustomerLedger;
use App\Models\Delivery;
use App\Models\Inventory;
use App\Models\Invoice;
use App\Models\Subscription;
use App\Services\Accounting\LedgerService;
use App\Services\Inventory\StockMovementService;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/**
 * ReportController - Business intelligence and reporting
 *
 * Generates comprehensive reports for deliveries, sales, inventory, and financials.
 * Aggregates data across operations for management insights.
 *
 * Features: Delivery reports, sales reports, stock movements, customer aging, financial summaries.
 * Authorization: Management-level access (owners, managers, accountants).
 * Multi-Tenancy: Branch-filtered reports with business-wide aggregation.
 *
 * @see App\Services\Inventory\StockMovementService
 * @see App\Services\Accounting\LedgerService
 */
class ReportController extends Controller
{
    use ApiResponse;

    public function __construct(
        private StockMovementService $stockService,
        private LedgerService $ledgerService
    ) {}

    /**
     * Resolve the effective branch scope for report queries.
     *
     * Isolation: staff roles (manager/accountant/...) are locked to their own
     * branch — a foreign branch_id is rejected outright. Owners (portal /
     * business) may narrow by branch_id or branch context; business owners are
     * additionally confined to their own business by PortalOwnerContextScope.
     */
    private function resolveBranchScope(Request $request): ?string
    {
        $user = $request->user();

        if (! $user->hasRole('portal_owner') && ! $user->hasRole('business_owner')) {
            if ($request->has('branch_id') && $request->branch_id !== $user->branch_id) {
                abort(403, 'You can only view data for your own branch');
            }

            return $user->branch_id;
        }

        if ($request->has('branch_id')) {
            return $request->branch_id;
        }

        return $request->attributes->get('portal_branch_context');
    }

    /**
     * Delivery report
     */
    public function deliveries(Request $request)
    {
        $validator = \Illuminate\Support\Facades\Validator::make($request->all(), [
            'date_from' => 'date',
            'date_to' => 'date|after_or_equal:date_from',
            'branch_id' => 'uuid|exists:branches,id',
            'status' => 'in:pending,assigned,delivered,failed,cancelled',
            'slot' => 'in:morning,evening',
        ]);

        if ($validator->fails()) {
            return $this->validationErrorResponse($validator->errors()->toArray());
        }

        $query = Delivery::query()
            ->with(['customer', 'productVariant', 'assignedTo'])
            ->whereBetween('delivery_date', [
                $request->date_from ?? now()->toDateString(),
                $request->date_to ?? now()->toDateString(),
            ]);

        // Isolation: reports are always confined to the caller's branch scope.
        $branchId = $this->resolveBranchScope($request);
        if ($branchId) {
            $query->whereHas('customer', function ($q) use ($branchId) {
                $q->where('branch_id', $branchId);
            });
        }

        if ($request->has('status')) {
            $query->where('status', $request->status);
        }

        if ($request->has('slot')) {
            $query->where('delivery_slot', $request->slot);
        }

        $deliveries = $query->orderBy('delivery_date')->orderBy('delivery_slot')->get();

        // Group by status for summary
        $summary = $deliveries->groupBy('status')->map(function ($items, $status) {
            return [
                'status' => $status,
                'count' => $items->count(),
                'total_amount' => $items->where('status', 'delivered')->sum('total_amount'),
            ];
        })->values();

        return $this->successResponse([
            'deliveries' => $deliveries,
            'summary' => $summary,
            'total_count' => $deliveries->count(),
            'total_amount' => $deliveries->where('status', 'delivered')->sum('total_amount'),
        ], 'Delivery report generated successfully');
    }

    /**
     * Sales report
     */
    public function sales(Request $request)
    {
        $validator = \Illuminate\Support\Facades\Validator::make($request->all(), [
            'date_from' => 'date',
            'date_to' => 'date|after_or_equal:date_from',
            'branch_id' => 'uuid|exists:branches,id',
            'type' => 'in:counter,subscription',
        ]);

        if ($validator->fails()) {
            return $this->validationErrorResponse($validator->errors()->toArray());
        }

        $dateFrom = $request->date_from ?? now()->toDateString();
        $dateTo = $request->date_to ?? now()->toDateString();

        // Counter sales
        $counterSalesQuery = CounterSale::query()
            ->with(['customer', 'items.productVariant'])
            ->whereBetween('sale_date', [$dateFrom, $dateTo]);

        // Isolation: reports are always confined to the caller's branch scope.
        $branchId = $this->resolveBranchScope($request);
        if ($branchId) {
            $counterSalesQuery->where('branch_id', $branchId);
        }

        $counterSales = $counterSalesQuery->get();

        // Subscription deliveries (delivered only)
        $deliveriesQuery = Delivery::query()
            ->with(['customer', 'productVariant'])
            ->whereBetween('delivery_date', [$dateFrom, $dateTo])
            ->where('status', 'delivered');

        if ($branchId) {
            $deliveriesQuery->whereHas('customer', function ($q) use ($branchId) {
                $q->where('branch_id', $branchId);
            });
        }

        $deliveries = $deliveriesQuery->get();

        $totalCounterSales = $counterSales->sum('total_amount');
        $totalDeliveries = $deliveries->sum('total_amount');
        $grandTotal = $totalCounterSales + $totalDeliveries;

        return $this->successResponse([
            'counter_sales' => [
                'items' => $counterSales,
                'total_count' => $counterSales->count(),
                'total_amount' => $totalCounterSales,
            ],
            'subscription_deliveries' => [
                'items' => $deliveries,
                'total_count' => $deliveries->count(),
                'total_amount' => $totalDeliveries,
            ],
            'summary' => [
                'total_transactions' => $counterSales->count() + $deliveries->count(),
                'total_amount' => $grandTotal,
                'date_range' => [
                    'from' => $dateFrom,
                    'to' => $dateTo,
                ],
            ],
        ], 'Sales report generated successfully');
    }

    /**
     * Stock movements report
     */
    public function stockMovements(Request $request)
    {
        $validator = \Illuminate\Support\Facades\Validator::make($request->all(), [
            'branch_id' => 'required|uuid|exists:branches,id',
            'product_variant_id' => 'uuid|exists:product_variants,id',
            'days' => 'integer|min:1|max:90',
        ]);

        if ($validator->fails()) {
            return $this->validationErrorResponse($validator->errors()->toArray());
        }

        // Isolation: the requested branch must be within the caller's scope.
        $branchId = $this->resolveBranchScope($request);

        $movements = $this->stockService->getMovementHistory(
            $branchId,
            $request->product_variant_id,
            $request->days ?? 30
        );

        return $this->successResponse($movements, 'Stock movements retrieved successfully');
    }

    /**
     * Customer aging report
     */
    public function customerAging(Request $request)
    {
        $validator = \Illuminate\Support\Facades\Validator::make($request->all(), [
            'branch_id' => 'uuid|exists:branches,id',
            'days_overdue' => 'integer|min:0',
        ]);

        if ($validator->fails()) {
            return $this->validationErrorResponse($validator->errors()->toArray());
        }

        $query = CustomerLedger::query()
            ->where('balance', '>', 0)
            ->with(['customer'])
            ->orderBy('balance', 'desc');

        // Isolation: reports are always confined to the caller's branch scope.
        $branchId = $this->resolveBranchScope($request);
        if ($branchId) {
            $query->whereHas('customer', function ($q) use ($branchId) {
                $q->where('branch_id', $branchId);
            });
        }

        $customers = $query->get()->map(function ($ledger) {
            $daysOverdue = 0;
            if ($ledger->customer->invoices()->exists()) {
                $oldestInvoice = $ledger->customer->invoices()
                    ->where('balance', '>', 0)
                    ->orderBy('due_date')
                    ->first();

                if ($oldestInvoice && $oldestInvoice->due_date < now()->toDateString()) {
                    $daysOverdue = now()->diffInDays($oldestInvoice->due_date);
                }
            }

            return [
                'customer_id' => $ledger->customer_id,
                'customer_name' => $ledger->customer->name,
                'customer_code' => $ledger->customer->customer_code,
                'phone' => $ledger->customer->phone,
                'outstanding_balance' => $ledger->balance,
                'days_overdue' => $daysOverdue,
                'last_transaction_date' => $ledger->created_at->toDateString(),
            ];
        });

        if ($request->has('days_overdue')) {
            $customers = $customers->filter(function ($customer) use ($request) {
                return $customer['days_overdue'] >= $request->days_overdue;
            });
        }

        return $this->successResponse([
            'customers' => $customers->values(),
            'summary' => [
                'total_customers' => $customers->count(),
                'total_outstanding' => $customers->sum('outstanding_balance'),
                'average_balance' => $customers->count() > 0
                    ? round($customers->sum('outstanding_balance') / $customers->count(), 2)
                    : 0,
            ],
        ], 'Customer aging report generated successfully');
    }

    /**
     * Current stock levels report
     */
    public function stockLevels(Request $request)
    {
        $validator = \Illuminate\Support\Facades\Validator::make($request->all(), [
            'branch_id' => 'required|uuid|exists:branches,id',
            'low_stock_only' => 'boolean',
            'threshold' => 'numeric|min:0',
        ]);

        if ($validator->fails()) {
            return $this->validationErrorResponse($validator->errors()->toArray());
        }

        // Isolation: the requested branch must be within the caller's scope.
        $stockLevels = $this->stockService->getCurrentStockLevels($this->resolveBranchScope($request));

        if ($request->boolean('low_stock_only')) {
            $threshold = $request->threshold ?? 10; // Default threshold
            $stockLevels = array_filter($stockLevels, function ($item) use ($threshold) {
                return $item['package_count'] <= $threshold;
            });
        }

        return $this->successResponse([
            'stock_levels' => array_values($stockLevels),
            'summary' => [
                'total_items' => count($stockLevels),
                'low_stock_items' => count(array_filter($stockLevels, function ($item) {
                    return $item['package_count'] <= 10;
                })),
                'out_of_stock_items' => count(array_filter($stockLevels, function ($item) {
                    return $item['package_count'] <= 0;
                })),
            ],
        ], 'Stock levels report generated successfully');
    }

    /**
     * Invoice report
     */
    public function invoices(Request $request)
    {
        $validator = \Illuminate\Support\Facades\Validator::make($request->all(), [
            'month' => 'date_format:Y-m',
            'status' => 'in:draft,pending,paid,partially_paid,overdue,cancelled',
            'branch_id' => 'uuid|exists:branches,id',
        ]);

        if ($validator->fails()) {
            return $this->validationErrorResponse($validator->errors()->toArray());
        }

        $query = Invoice::query()
            ->with(['customer'])
            ->orderBy('invoice_month', 'desc');

        if ($request->has('month')) {
            $query->where('invoice_month', $request->month);
        }

        if ($request->has('status')) {
            $query->where('status', $request->status);
        }

        // Isolation: reports are always confined to the caller's branch scope.
        $branchId = $this->resolveBranchScope($request);
        if ($branchId) {
            $query->whereHas('customer', function ($q) use ($branchId) {
                $q->where('branch_id', $branchId);
            });
        }

        // Clone base query BEFORE pagination for accurate aggregates
        $baseQuery = clone $query;
        $invoices = $query->paginate(20);

        // Global summary across all matched records (not just current page).
        // Drop the pagination ORDER BY first — toBase() aggregates must not
        // carry a non-grouped ORDER BY column (PostgreSQL rejects it).
        $totals = $baseQuery->reorder()
            ->toBase()
            ->selectRaw('COALESCE(SUM(total_amount),0) as total_amount, COALESCE(SUM(paid_amount),0) as paid_amount, COALESCE(SUM(balance),0) as outstanding_amount')
            ->first();

        $summary = [
            'total_invoices' => $invoices->total(),
            'total_amount' => (float) ($totals->total_amount ?? 0),
            'paid_amount' => (float) ($totals->paid_amount ?? 0),
            'outstanding_amount' => (float) ($totals->outstanding_amount ?? 0),
        ];

        return $this->successResponse([
            'invoices' => $invoices,
            'summary' => $summary,
        ], 'Invoice report generated successfully');
    }

    /**
     * Export report
     */
    public function export(Request $request)
    {
        $validator = \Illuminate\Support\Facades\Validator::make($request->all(), [
            'report_type' => 'required|in:deliveries,sales,stock,customer_aging',
            'format' => 'required|in:csv,pdf,excel',
            'filters' => 'array',
        ]);

        if ($validator->fails()) {
            return $this->validationErrorResponse($validator->errors()->toArray());
        }

        // Generate export file (simplified - in production would use proper export library)
        $filename = "{$request->report_type}_report_".now()->format('Y-m-d_H-i-s').".{$request->format}";
        $path = storage_path("app/exports/{$filename}");

        // Ensure export directory exists
        if (! file_exists(dirname($path))) {
            mkdir(dirname($path), 0755, true);
        }

        // Generate basic CSV export as example
        if ($request->format === 'csv') {
            $this->generateCsvExport(
                $request->report_type,
                $request->filters ?? [],
                $path,
                $this->resolveBranchScope($request)
            );
        }

        return $this->successResponse([
            'download_url' => "/exports/{$filename}",
            'filename' => $filename,
        ], 'Export generated successfully');
    }

    /**
     * Generate CSV export (simplified implementation)
     */
    private function generateCsvExport(string $reportType, array $filters, string $path, ?string $branchId = null): void
    {
        $fp = fopen($path, 'w');

        switch ($reportType) {
            case 'deliveries':
                fputcsv($fp, ['Date', 'Customer', 'Product', 'Quantity', 'Amount', 'Status']);
                $deliveries = Delivery::query()
                    ->with(['customer', 'productVariant'])
                    ->whereBetween('delivery_date', [
                        $filters['date_from'] ?? now()->toDateString(),
                        $filters['date_to'] ?? now()->toDateString(),
                    ]);

                // Isolation: exports are always confined to the caller's branch scope.
                if ($branchId) {
                    $deliveries->whereHas('customer', function ($q) use ($branchId) {
                        $q->where('branch_id', $branchId);
                    });
                }

                $deliveries = $deliveries->get();

                foreach ($deliveries as $delivery) {
                    $qty = $delivery->delivered_package_count ?? $delivery->package_quantity;
                    fputcsv($fp, [
                        $delivery->delivery_date,
                        optional($delivery->customer)->name,
                        optional($delivery->productVariant)->name,
                        $qty,
                        $delivery->total_amount,
                        $delivery->status,
                    ]);
                }
                break;

            case 'sales':
                fputcsv($fp, ['Date', 'Type', 'Customer', 'Product', 'Quantity', 'Amount']);
                // Implementation similar to deliveries
                break;

                // Add other report types as needed
        }

        fclose($fp);
    }

    /**
     * Dashboard statistics
     */
    public function stats(Request $request)
    {
        $validator = \Illuminate\Support\Facades\Validator::make($request->all(), [
            'date_from' => 'required|date',
            'date_to' => 'required|date|after_or_equal:date_from',
            'branch_id' => 'nullable|uuid|exists:branches,id',
        ]);

        if ($validator->fails()) {
            return $this->validationErrorResponse($validator->errors()->toArray());
        }

        $branchId = $this->resolveBranchId($request);
        $dateFrom = $request->date_from;
        $dateTo = $request->date_to;

        // Calculate statistics
        $sales = $this->calculateSalesStats($branchId, $dateFrom, $dateTo);
        $deliveries = $this->calculateDeliveryStats($branchId, $dateFrom, $dateTo);
        $customers = $this->calculateCustomerStats($branchId, $dateFrom, $dateTo);
        $inventory = $this->calculateInventoryStats($branchId);

        return $this->successResponse([
            'sales' => $sales,
            'deliveries' => $deliveries,
            'customers' => $customers,
            'inventory' => $inventory,
            'meta' => [
                'date_range' => [
                    'from' => $dateFrom,
                    'to' => $dateTo,
                ],
                'branch_id' => $branchId,
                'generated_at' => now()->toIso8601String(),
            ],
        ], 'Dashboard statistics retrieved successfully');
    }

    /**
     * Sales trend over time
     */
    public function salesTrend(Request $request)
    {
        $validator = \Illuminate\Support\Facades\Validator::make($request->all(), [
            'date_from' => 'required|date',
            'date_to' => 'required|date|after_or_equal:date_from',
            'branch_id' => 'nullable|uuid|exists:branches,id',
            'group_by' => 'in:day,week,month',
        ]);

        if ($validator->fails()) {
            return $this->validationErrorResponse($validator->errors()->toArray());
        }

        $branchId = $this->resolveBranchId($request);
        $dateFrom = Carbon::parse($request->date_from);
        $dateTo = Carbon::parse($request->date_to);
        $groupBy = $request->group_by ?? 'day';

        $trendData = [];
        $currentDate = $dateFrom->copy();

        while ($currentDate->lte($dateTo)) {
            $dateStr = $currentDate->toDateString();

            // Counter sales for this date
            $counterSalesQuery = CounterSale::where('sale_date', $dateStr);
            if ($branchId) {
                $counterSalesQuery->where('branch_id', $branchId);
            }
            $counterAmount = $counterSalesQuery->sum('total_amount');
            $counterCount = $counterSalesQuery->count();

            // Subscription deliveries for this date
            $deliveriesQuery = Delivery::where('delivery_date', $dateStr)
                ->where('status', 'delivered');

            if ($branchId) {
                $deliveriesQuery->whereHas('customer', function ($q) use ($branchId) {
                    $q->where('branch_id', $branchId);
                });
            }

            $deliveryAmount = $deliveriesQuery->sum('total_amount');
            $deliveryCount = $deliveriesQuery->count();

            $trendData[] = [
                'date' => $dateStr,
                'label' => $currentDate->format('D'), // Mon, Tue, etc.
                'sales' => round((float) $counterAmount + (float) $deliveryAmount, 2),
                'deliveries' => $deliveryCount,
                'counter_sales' => round((float) $counterAmount, 2),
                'subscription_sales' => round((float) $deliveryAmount, 2),
            ];

            $currentDate->addDay();
        }

        return $this->successResponse([
            'data' => $trendData,
            'meta' => [
                'date_range' => [
                    'from' => $request->date_from,
                    'to' => $request->date_to,
                ],
                'group_by' => $groupBy,
                'branch_id' => $branchId,
            ],
        ], 'Sales trend report generated successfully');
    }

    /**
     * Delivery status distribution
     */
    public function deliveryStatus(Request $request)
    {
        $validator = \Illuminate\Support\Facades\Validator::make($request->all(), [
            'date_from' => 'required|date',
            'date_to' => 'required|date|after_or_equal:date_from',
            'branch_id' => 'nullable|uuid|exists:branches,id',
        ]);

        if ($validator->fails()) {
            return $this->validationErrorResponse($validator->errors()->toArray());
        }

        $branchId = $this->resolveBranchId($request);

        $query = Delivery::whereBetween('delivery_date', [$request->date_from, $request->date_to]);

        if ($branchId) {
            $query->whereHas('customer', function ($q) use ($branchId) {
                $q->where('branch_id', $branchId);
            });
        }

        $deliveries = $query->get();
        $total = $deliveries->count();

        $statusData = [];
        $statuses = ['delivered' => 'Completed', 'pending' => 'Pending', 'assigned' => 'Assigned', 'failed' => 'Failed'];

        foreach ($statuses as $key => $label) {
            $count = $deliveries->where('status', $key)->count();
            if ($key === 'pending' || $key === 'assigned') {
                // Combine pending and assigned into "Pending"
                continue;
            }
            $percentage = $total > 0 ? round(($count / $total) * 100, 1) : 0;

            $statusData[] = [
                'status' => $label,
                'count' => $count,
                'percentage' => $percentage,
                'total_amount' => $deliveries->where('status', $key)->sum('total_amount'),
            ];
        }

        // Add combined pending
        $pendingCount = $deliveries->whereIn('status', ['pending', 'assigned'])->count();
        $pendingPercentage = $total > 0 ? round(($pendingCount / $total) * 100, 1) : 0;
        array_splice($statusData, 1, 0, [[
            'status' => 'Pending',
            'count' => $pendingCount,
            'percentage' => $pendingPercentage,
            'total_amount' => $deliveries->whereIn('status', ['pending', 'assigned'])->sum('total_amount'),
        ]]);

        return $this->successResponse([
            'data' => $statusData,
            'meta' => [
                'total_deliveries' => $total,
                'date_range' => [
                    'from' => $request->date_from,
                    'to' => $request->date_to,
                ],
                'branch_id' => $branchId,
            ],
        ], 'Delivery status report generated successfully');
    }

    /**
     * Top products by sales
     */
    public function topProducts(Request $request)
    {
        $validator = \Illuminate\Support\Facades\Validator::make($request->all(), [
            'limit' => 'integer|min:1|max:50',
            'date_from' => 'nullable|date',
            'date_to' => 'nullable|date|after_or_equal:date_from',
            'branch_id' => 'nullable|uuid|exists:branches,id',
        ]);

        if ($validator->fails()) {
            return $this->validationErrorResponse($validator->errors()->toArray());
        }

        $branchId = $this->resolveBranchId($request);
        $limit = $request->limit ?? 5;
        $dateFrom = $request->date_from ?? now()->subDays(30)->toDateString();
        $dateTo = $request->date_to ?? now()->toDateString();

        // Get sales from counter_sale_items
        $counterProducts = DB::table('counter_sale_items')
            ->join('counter_sales', 'counter_sale_items.counter_sale_id', '=', 'counter_sales.id')
            ->join('product_variants', 'counter_sale_items.product_variant_id', '=', 'product_variants.id')
            ->select(
                'product_variants.id as product_id',
                'product_variants.name as product_name',
                DB::raw('SUM(counter_sale_items.package_quantity) as sales_units'),
                DB::raw('SUM(counter_sale_items.total_amount) as revenue')
            )
            ->whereBetween('counter_sales.sale_date', [$dateFrom, $dateTo]);

        if ($branchId) {
            $counterProducts->where('counter_sales.branch_id', $branchId);
        }

        $counterProducts = $counterProducts
            ->groupBy('product_variants.id', 'product_variants.name')
            ->get();

        // Get sales from deliveries
        $deliveryProducts = Delivery::with('productVariant')
            ->whereBetween('delivery_date', [$dateFrom, $dateTo])
            ->where('status', 'delivered');

        if ($branchId) {
            $deliveryProducts->whereHas('customer', function ($q) use ($branchId) {
                $q->where('branch_id', $branchId);
            });
        }

        $deliveryProducts = $deliveryProducts->get()
            ->groupBy('product_variant_id')
            ->map(function ($items) {
                $first = $items->first();

                return [
                    'product_id' => $first->product_variant_id,
                    'product_name' => $first->productVariant->name,
                    'sales_units' => $items->sum('delivered_package_count'),
                    'revenue' => $items->sum('total_amount'),
                ];
            });

        // Merge and aggregate
        $allProducts = collect();

        foreach ($counterProducts as $cp) {
            $allProducts->push([
                'product_id' => $cp->product_id,
                'product_name' => $cp->product_name,
                'sales_units' => (int) $cp->sales_units,
                'revenue' => (float) $cp->revenue,
            ]);
        }

        foreach ($deliveryProducts as $dp) {
            $existing = $allProducts->firstWhere('product_id', $dp['product_id']);
            if ($existing) {
                // Update existing product - transform collection
                $allProducts = $allProducts->map(function ($item) use ($dp) {
                    if ($item['product_id'] === $dp['product_id']) {
                        $item['sales_units'] += $dp['sales_units'];
                        $item['revenue'] += $dp['revenue'];
                    }

                    return $item;
                });
            } else {
                $allProducts->push($dp);
            }
        }

        // Sort by revenue and take top N
        $topProducts = $allProducts->sortByDesc('revenue')->take($limit)->values();

        return $this->successResponse([
            'data' => $topProducts,
            'meta' => [
                'limit' => $limit,
                'date_range' => [
                    'from' => $dateFrom,
                    'to' => $dateTo,
                ],
                'branch_id' => $branchId,
            ],
        ], 'Top products report generated successfully');
    }

    /**
     * Helper: Resolve branch ID based on user role
     */
    private function resolveBranchId(Request $request)
    {
        $branchId = $request->branch_id;

        if (! $branchId) {
            $user = $request->user();
            if ($user && ! $user->hasAnyRole(['portal_owner', 'business_owner'])) {
                $branchId = $user->branch_id;
            }
        }

        return $branchId;
    }

    /**
     * Helper: Calculate sales statistics
     */
    private function calculateSalesStats($branchId, $dateFrom, $dateTo)
    {
        // Counter sales
        $counterSalesQuery = CounterSale::whereBetween('sale_date', [$dateFrom, $dateTo]);
        if ($branchId) {
            $counterSalesQuery->where('branch_id', $branchId);
        }
        $counterSales = $counterSalesQuery->sum('total_amount');

        // Subscription deliveries (delivered only)
        $subscriptionSalesQuery = Delivery::whereBetween('delivery_date', [$dateFrom, $dateTo])
            ->where('status', 'delivered');

        if ($branchId) {
            $subscriptionSalesQuery->whereHas('customer', function ($q) use ($branchId) {
                $q->where('branch_id', $branchId);
            });
        }

        $subscriptionSales = $subscriptionSalesQuery->sum('total_amount');
        $totalSales = $counterSales + $subscriptionSales;

        // Today's sales
        $today = now()->toDateString();
        $todayCounterQuery = CounterSale::where('sale_date', $today);
        if ($branchId) {
            $todayCounterQuery->where('branch_id', $branchId);
        }
        $todayCounter = $todayCounterQuery->sum('total_amount');

        $todayDeliveryQuery = Delivery::where('delivery_date', $today)->where('status', 'delivered');
        if ($branchId) {
            $todayDeliveryQuery->whereHas('customer', function ($q) use ($branchId) {
                $q->where('branch_id', $branchId);
            });
        }
        $todayDelivery = $todayDeliveryQuery->sum('total_amount');
        $todaySales = $todayCounter + $todayDelivery;

        // Week's sales
        $weekStart = now()->startOfWeek()->toDateString();
        $weekEnd = now()->endOfWeek()->toDateString();
        $weekCounterQuery = CounterSale::whereBetween('sale_date', [$weekStart, $weekEnd]);
        if ($branchId) {
            $weekCounterQuery->where('branch_id', $branchId);
        }
        $weekCounter = $weekCounterQuery->sum('total_amount');

        $weekDeliveryQuery = Delivery::whereBetween('delivery_date', [$weekStart, $weekEnd])
            ->where('status', 'delivered');
        if ($branchId) {
            $weekDeliveryQuery->whereHas('customer', function ($q) use ($branchId) {
                $q->where('branch_id', $branchId);
            });
        }
        $weekDelivery = $weekDeliveryQuery->sum('total_amount');
        $weekSales = $weekCounter + $weekDelivery;

        // Calculate growth (compare with previous period)
        $periodLength = Carbon::parse($dateFrom)->diffInDays($dateTo);
        $previousPeriodFrom = Carbon::parse($dateFrom)->subDays($periodLength)->toDateString();
        $previousPeriodTo = Carbon::parse($dateFrom)->subDay()->toDateString();

        $previousCounterQuery = CounterSale::whereBetween('sale_date', [$previousPeriodFrom, $previousPeriodTo]);
        if ($branchId) {
            $previousCounterQuery->where('branch_id', $branchId);
        }
        $previousCounter = $previousCounterQuery->sum('total_amount');

        $previousDeliveryQuery = Delivery::whereBetween('delivery_date', [$previousPeriodFrom, $previousPeriodTo])
            ->where('status', 'delivered');
        if ($branchId) {
            $previousDeliveryQuery->whereHas('customer', function ($q) use ($branchId) {
                $q->where('branch_id', $branchId);
            });
        }
        $previousDelivery = $previousDeliveryQuery->sum('total_amount');
        $previousSales = $previousCounter + $previousDelivery;

        $growth = $previousSales > 0
            ? round((($totalSales - $previousSales) / $previousSales) * 100, 2)
            : 0;

        return [
            'today' => round($todaySales, 2),
            'week' => round($weekSales, 2),
            'month' => round($totalSales, 2),
            'growth' => $growth,
            'currency' => 'INR',
        ];
    }

    /**
     * Helper: Calculate delivery statistics
     */
    private function calculateDeliveryStats($branchId, $dateFrom, $dateTo)
    {
        $query = Delivery::whereBetween('delivery_date', [$dateFrom, $dateTo]);

        if ($branchId) {
            $query->whereHas('customer', function ($q) use ($branchId) {
                $q->where('branch_id', $branchId);
            });
        }

        $deliveries = $query->get();
        $total = $deliveries->count();
        $completed = $deliveries->where('status', 'delivered')->count();
        $pending = $deliveries->whereIn('status', ['pending', 'assigned'])->count();
        $failed = $deliveries->where('status', 'failed')->count();

        $completionRate = $total > 0 ? round(($completed / $total) * 100, 1) : 0;

        return [
            'total' => $total,
            'completed' => $completed,
            'pending' => $pending,
            'failed' => $failed,
            'completion_rate' => $completionRate,
        ];
    }

    /**
     * Helper: Calculate customer statistics
     */
    private function calculateCustomerStats($branchId, $dateFrom, $dateTo)
    {
        $customerQuery = Customer::where('is_active', true);
        if ($branchId) {
            $customerQuery->where('branch_id', $branchId);
        }
        $totalCustomers = $customerQuery->count();

        $subscriptionQuery = Subscription::where('is_active', true)
            ->where('is_paused', false);
        if ($branchId) {
            $subscriptionQuery->where('branch_id', $branchId);
        }
        $activeSubscriptions = $subscriptionQuery->distinct('customer_id')->count('customer_id');

        $newCustomerQuery = Customer::whereBetween('join_date', [$dateFrom, $dateTo]);
        if ($branchId) {
            $newCustomerQuery->where('branch_id', $branchId);
        }
        $newCustomers = $newCustomerQuery->count();

        return [
            'total' => $totalCustomers,
            'active' => $activeSubscriptions,
            'new_this_month' => $newCustomers,
        ];
    }

    /**
     * Helper: Calculate inventory statistics
     */
    private function calculateInventoryStats($branchId)
    {
        $inventoryQuery = Inventory::query();
        if ($branchId) {
            $inventoryQuery->where('branch_id', $branchId);
        }

        $inventory = $inventoryQuery->get();
        $totalProducts = $inventory->count();
        $lowStock = $inventory->where('package_count', '<=', 10)->count();
        $outOfStock = $inventory->where('package_count', '<=', 0)->count();

        return [
            'total_products' => $totalProducts,
            'low_stock' => $lowStock,
            'out_of_stock' => $outOfStock,
        ];
    }
}
