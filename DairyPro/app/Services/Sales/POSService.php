<?php

declare(strict_types=1);

namespace App\Services\Sales;

use App\Models\CounterSale;
use App\Models\CounterSaleItem;
use App\Models\Customer;
use App\Services\Accounting\LedgerService;
use App\Services\Inventory\StockMovementService;
use Illuminate\Support\Facades\DB;

/**
 * POSService - Point of Sale transaction processing
 *
 * Orchestrates counter sales with integrated inventory and ledger management.
 * Handles walk-in and registered customer transactions with prepaid wallet support.
 *
 * Transaction Flow:
 * 1. Validate sale items and calculate total
 * 2. Create CounterSale record
 * 3. Create CounterSaleItem records for each product
 * 4. Deduct inventory for each item (StockMovementService)
 * 5. Record in customer ledger if customer linked (LedgerService)
 *    - First consume prepaid balance if available
 *    - Remaining amount creates debt or requires immediate payment
 * 6. Generate receipt data
 *
 * Prepaid Wallet Logic:
 * - use_prepaid_balance=true: Attempts to consume full amount from wallet
 * - prepaid_amount specified: Consumes exact amount (partial wallet usage)
 * - Remainder creates debt if payment_status != 'paid'
 * - Prevents overdraft (validates sufficient prepaid balance)
 *
 * Payment Handling:
 * - payment_status='paid': Immediate payment (cash/UPI/card/cheque)
 * - payment_status='pending': Credit sale, creates ledger debt
 * - payment_method: Stored only if paid via physical method
 *
 * Inventory Integration:
 * - Real-time stock deduction (package-based)
 * - Validates sufficient inventory before sale
 * - Creates stock movement records
 * - Prevents negative inventory
 *
 * @see App\Services\Inventory\StockMovementService
 * @see App\Services\Accounting\LedgerService
 * @see App\Models\CounterSale
 */
class POSService
{
    public function __construct(
        private StockMovementService $stockService,
        private LedgerService $ledgerService
    ) {}

    /**
     * Check if phone number matches existing customer
     */
    public function checkCustomerByPhone(string $phone, string $branchId): ?array
    {
        $customer = Customer::query()
            ->where('phone', $phone)
            ->where('branch_id', $branchId)
            ->where('is_active', true)
            ->first();

        if ($customer) {
            return [
                'exists' => true,
                'customer_id' => $customer->id,
                'customer_name' => $customer->name,
                'customer_code' => $customer->customer_code,
                'warning' => "Customer '{$customer->name}' ({$customer->phone}) exists. Link this sale?",
            ];
        }

        return ['exists' => false];
    }

    /**
     * Process counter sale
     */
    public function processCounterSale(array $saleData): array
    {
        DB::beginTransaction();
        try {
            // Validate items
            if (empty($saleData['items'])) {
                throw new \Exception('Sale must have at least one item');
            }

            $totalAmount = 0;
            foreach ($saleData['items'] as $item) {
                $totalAmount += $item['package_quantity'] * $item['unit_price'];
            }

            // Normalize prepaid amount (supports full or partial consumption).
            // Only explicit truthy values enable wallet consumption: a string
            // 'false'/'0' from a non-JSON client must not trigger it (audit M2).
            $usePrepaid = ($saleData['use_prepaid_balance'] ?? false) === true
                || $saleData['use_prepaid_balance'] === 'true'
                || $saleData['use_prepaid_balance'] === '1';

            $prepaidAmount = 0.0;
            if ($usePrepaid && empty($saleData['prepaid_amount'])) {
                // Backward compatibility: consume full amount
                $prepaidAmount = $totalAmount;
            } elseif (isset($saleData['prepaid_amount']) && (float) $saleData['prepaid_amount'] > 0) {
                $prepaidAmount = max(0.0, min((float) $saleData['prepaid_amount'], $totalAmount));
            }

            // Determine persisted payment method based on status and prepaid consumption
            $paymentStatus = $saleData['payment_status'] ?? 'paid';
            $remainder = $totalAmount - $prepaidAmount;
            $persistedMethod = null;
            if ($paymentStatus === 'paid' && $remainder > 0) {
                $persistedMethod = $saleData['payment_method'] ?? null; // paid now via a method
            }

            // Create counter sale
            $sale = CounterSale::create([
                'business_id' => $saleData['business_id'],
                'branch_id' => $saleData['branch_id'],
                'customer_id' => $saleData['customer_id'] ?? null,
                'sale_date' => $saleData['sale_date'] ?? now()->toDateString(),
                'total_amount' => $totalAmount,
                'payment_method' => $persistedMethod,
                'payment_status' => $paymentStatus,
                'created_by' => $saleData['created_by'],
            ]);

            // Create sale items and deduct stock
            foreach ($saleData['items'] as $itemData) {
                $packageQty = (int) $itemData['package_quantity'];

                $item = CounterSaleItem::create([
                    'business_id' => $saleData['business_id'],
                    'branch_id' => $saleData['branch_id'],
                    'counter_sale_id' => $sale->id,
                    'product_variant_id' => $itemData['product_variant_id'],
                    'package_quantity' => $packageQty,
                    'unit_price' => $itemData['unit_price'],
                    'total_amount' => $packageQty * $itemData['unit_price'],
                ]);

                // Deduct stock immediately for counter sales (package-based)
                $this->stockService->addStock(
                    $saleData['branch_id'],
                    $itemData['product_variant_id'],
                    -$packageQty,  // Negative for deduction, INTEGER
                    'sale',
                    'Counter sale',
                    'counter_sale',
                    $sale->id,
                    $saleData['created_by']
                );
            }

            // Record in customer ledger based on payment handling
            if ($sale->customer_id) {
                // First, consume prepaid if any
                if ($prepaidAmount > 0) {
                    $this->ledgerService->recordCounterSalePrepaid(
                        $sale->customer_id,
                        $sale->id,
                        $prepaidAmount,
                        now()
                    );
                }

                // Remaining amount handling
                $remaining = $totalAmount - $prepaidAmount;
                if ($remaining > 0 && (($saleData['payment_status'] ?? 'paid') !== 'paid')) {
                    // Credit sale for the remaining (to be invoiced later)
                    $this->ledgerService->recordCounterSale(
                        $sale->customer_id,
                        $sale->id,
                        $remaining,
                        now()
                    );
                }
            }

            DB::commit();

            return [
                'success' => true,
                'sale_id' => $sale->id,
                'total_amount' => $totalAmount,
                'prepaid_amount' => $prepaidAmount,
                'receipt_data' => $this->generateReceiptData($sale),
            ];

        } catch (\Exception $e) {
            DB::rollBack();
            throw $e;
        }
    }

    /**
     * Generate receipt data
     */
    private function generateReceiptData(CounterSale $sale): array
    {
        $sale->load(['items.productVariant', 'customer', 'branch']);

        return [
            'sale_id' => $sale->id,
            'sale_date' => $sale->sale_date,
            'branch_name' => $sale->branch->name,
            'customer_name' => $sale->customer?->name ?? 'Walk-in Customer',
            'customer_phone' => $sale->customer?->phone,
            'items' => $sale->items->map(function ($item) {
                return [
                    'product_name' => $item->productVariant->name,
                    'package_quantity' => $item->package_quantity,
                    'unit_price' => $item->unit_price,
                    'total_amount' => $item->total_amount,
                ];
            })->toArray(),
            'total_amount' => $sale->total_amount,
            'payment_method' => $sale->payment_method,
            'payment_status' => $sale->payment_status,
        ];
    }

    /**
     * Get daily sales summary
     */
    public function getDailySalesSummary(string $branchId, string $date): array
    {
        $sales = CounterSale::query()
            ->where('branch_id', $branchId)
            ->where('sale_date', $date)
            ->with(['items'])
            ->get();

        $summary = [
            'total_sales' => $sales->count(),
            'total_amount' => $sales->sum('total_amount'),
            'payment_methods' => [],
            'top_products' => [],
        ];

        // Payment method breakdown
        $paymentMethods = $sales->groupBy('payment_method');
        foreach ($paymentMethods as $method => $methodSales) {
            $summary['payment_methods'][$method] = [
                'count' => $methodSales->count(),
                'amount' => $methodSales->sum('total_amount'),
            ];
        }

        // Top products
        $productSales = [];
        foreach ($sales as $sale) {
            foreach ($sale->items as $item) {
                $productId = $item->product_variant_id;
                if (! isset($productSales[$productId])) {
                    $productSales[$productId] = [
                        'product_name' => $item->productVariant->name ?? 'Unknown',
                        'packages_sold' => 0,
                        'total_amount' => 0,
                    ];
                }
                $productSales[$productId]['packages_sold'] += $item->package_quantity;
                $productSales[$productId]['total_amount'] += $item->total_amount;
            }
        }

        // Sort by packages sold
        uasort($productSales, function ($a, $b) {
            return $b['packages_sold'] <=> $a['packages_sold'];
        });

        $summary['top_products'] = array_slice($productSales, 0, 10);

        return $summary;
    }

    /**
     * Search sales by customer phone or name
     */
    public function searchSales(string $branchId, string $searchTerm, int $limit = 50): array
    {
        $query = CounterSale::query()
            ->where('branch_id', $branchId)
            ->with(['customer', 'items.productVariant']);

        if (is_numeric($searchTerm)) {
            // Search by phone
            $query->whereHas('customer', function ($q) use ($searchTerm) {
                $q->where('phone', 'LIKE', "%{$searchTerm}%");
            });
        } else {
            // Search by customer name
            $query->whereHas('customer', function ($q) use ($searchTerm) {
                $q->where('name', 'ILIKE', "%{$searchTerm}%");
            });
        }

        return $query->orderBy('created_at', 'desc')
            ->limit($limit)
            ->get()
            ->toArray();
    }

    /**
     * Get sale details by ID
     */
    public function getSaleDetails(string $saleId): array
    {
        $sale = CounterSale::query()
            ->with(['customer', 'branch', 'items.productVariant', 'createdBy'])
            ->findOrFail($saleId);

        return [
            'sale' => $sale->toArray(),
            'receipt_data' => $this->generateReceiptData($sale),
        ];
    }
}
