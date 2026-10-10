<?php

namespace App\Services\Inventory;

use App\Models\Inventory;
use App\Models\StockMovement;
use App\Models\Delivery;
use App\Models\ProductVariant;
use App\Exceptions\InsufficientStockException;
use Illuminate\Support\Facades\DB;

/**
 * StockMovementService - Inventory tracking and stock management
 * 
 * Core service for real-time inventory management with package-based tracking.
 * Maintains inventory levels and complete audit trail of all stock movements.
 * 
 * Package-Based Tracking:
 * - All inventory tracked in whole packages (bottles, pouches, etc.)
 * - package_count: Integer count of packages
 * - Stock movements recorded as package changes (±packages)
 * - Prevents negative inventory
 * 
 * Movement Types:
 * - delivery: Stock OUT for customer delivery
 * - sale: Stock OUT for counter sale
 * - purchase: Stock IN from supplier (goods receipt)
 * - adjustment: Manual correction (±packages)
 * - transfer: Inter-branch transfer (future)
 * - wastage: Stock OUT for spoilage/damage
 * - return: Stock IN from customer/supplier return
 * 
 * Transaction Safety:
 * - Uses database transactions with row locking (lockForUpdate)
 * - Prevents race conditions on inventory updates
 * - Creates immutable stock movement audit records
 * - Validates sufficient stock before deduction
 * 
 * Alert System:
 * - checkNextDayAlert(): Compares tomorrow's delivery requirements vs current stock
 * - 10% buffer for safety margin
 * - Severity levels: critical (<80% required) or warning (>=80%)
 * - Package-based calculations with content amount reporting
 * 
 * Key Features:
 * - Automatic inventory creation on first stock addition
 * - Complete movement history with before/after balances
 * - Reference tracking (links to deliveries, sales, receipts)
 * - User tracking (who performed movement)
 * - Prevents overselling (validates available stock)
 * 
 * @package App\Services\Inventory
 * @see App\Models\Inventory
 * @see App\Models\StockMovement
 */
class StockMovementService
{
    /**
     * Deduct stock when delivery is completed
     */
    public function deductForDelivery(Delivery $delivery): void
    {
        if ($delivery->status !== 'delivered') {
            throw new \Exception('Stock can only be deducted for delivered status');
        }

        $packagesToDeduct = $delivery->delivered_package_count ?? $delivery->package_quantity;

        DB::transaction(function () use ($delivery, $packagesToDeduct) {
            $inventory = Inventory::query()
                ->where('branch_id', $delivery->branch_id)
                ->where('product_variant_id', $delivery->product_variant_id)
                ->lockForUpdate()
                ->firstOrFail();

            if (!$inventory->hasSufficientPackages($packagesToDeduct)) {
                throw new InsufficientStockException(
                    "Insufficient stock. Required: {$packagesToDeduct} packages, Available: {$inventory->package_count} packages"
                );
            }

            $packagesBefore = $inventory->package_count;
            $packagesAfter = $packagesBefore - $packagesToDeduct;

            // Create stock movement record
            StockMovement::create([
                'branch_id' => $delivery->branch_id,
                'inventory_id' => $inventory->id,
                'movement_type' => 'delivery',
                'reference_type' => 'delivery',
                'reference_id' => $delivery->id,
                'package_change' => -$packagesToDeduct,  // Negative for OUT
                'package_count_before' => $packagesBefore,
                'package_count_after' => $packagesAfter,
                'created_by' => $delivery->assigned_to,
            ]);

            // Update inventory
            $inventory->update([
                'package_count' => $packagesAfter,
                'last_updated_at' => now(),
            ]);
        });
    }

    /**
     * Add stock (purchase, adjustment, etc.)
     * 
     * @param string $branchId Branch ID
     * @param string $productVariantId Product variant ID
     * @param int $packageQuantity Number of packages to add (can be negative for deduction)
     * @param string $movementType Type of movement
     * @param string|null $reason Reason for stock movement
     * @param string|null $referenceType Reference type (e.g., 'goods_receipt')
     * @param string|null $referenceId Reference ID
     * @param string|null $userId User who created this movement
     */
    public function addStock(
        string $branchId,
        string $productVariantId,
        int $packageQuantity,        // NOW INTEGER ONLY
        string $movementType,
        string $reason = null,
        string $referenceType = null,
        string $referenceId = null,
        string $userId = null
    ): void {
        DB::transaction(function () use (
            $branchId, $productVariantId, $packageQuantity, $movementType, 
            $reason, $referenceType, $referenceId, $userId
        ) {
            // Get or create inventory record
            $inventory = Inventory::query()
                ->where('branch_id', $branchId)
                ->where('product_variant_id', $productVariantId)
                ->lockForUpdate()
                ->first();

            if (!$inventory) {
                // Create inventory record with zero packages
                $inventory = Inventory::create([
                    'branch_id' => $branchId,
                    'product_variant_id' => $productVariantId,
                    'package_count' => 0,
                ]);
            }

            $packagesBefore = $inventory->package_count;
            $packagesAfter = $packagesBefore + $packageQuantity;

            // Prevent negative inventory
            if ($packagesAfter < 0) {
                throw new \Exception(
                    "Cannot deduct {$packageQuantity} packages. Only {$packagesBefore} packages available."
                );
            }

            // Create stock movement record
            StockMovement::create([
                'branch_id' => $branchId,
                'inventory_id' => $inventory->id,
                'movement_type' => $movementType,
                'reference_type' => $referenceType,
                'reference_id' => $referenceId,
                'package_change' => $packageQuantity,  // Can be positive or negative
                'package_count_before' => $packagesBefore,
                'package_count_after' => $packagesAfter,
                'reason' => $reason,
                'created_by' => $userId,
            ]);

            // Update inventory
            $inventory->update([
                'package_count' => $packagesAfter,
                'last_updated_at' => now(),
            ]);
        });
    }

    /**
     * Check next-day stock requirements (package-based)
     */
    public function checkNextDayAlert(string $branchId): array
    {
        $tomorrow = now()->addDay()->toDateString();

        $required = DB::table('deliveries')
            ->where('delivery_date', $tomorrow)
            ->where('status', 'pending')
            ->join('customers', 'deliveries.customer_id', '=', 'customers.id')
            ->where('customers.branch_id', $branchId)
            ->join('product_variants as pv', 'deliveries.product_variant_id', '=', 'pv.id')
            ->groupBy('deliveries.product_variant_id')
            ->select(
                'deliveries.product_variant_id',
                DB::raw('SUM(deliveries.package_quantity) as total_packages_required'),
                DB::raw('MIN(pv.name) as product_name'),
                DB::raw('MIN(pv.content_quantity) as content_quantity'),
                DB::raw('MIN(pv.content_unit) as content_unit')
            )
            ->get();

        $alerts = [];
        $buffer = 1.1; // 10% buffer

        foreach ($required as $req) {
            $inventory = Inventory::query()
                ->where('branch_id', $branchId)
                ->where('product_variant_id', $req->product_variant_id)
                ->first();

            $availablePackages = $inventory?->package_count ?? 0;
            $requiredPackages = (int) $req->total_packages_required;
            $requiredPackagesWithBuffer = (int) ceil($requiredPackages * $buffer);

            if ($availablePackages < $requiredPackagesWithBuffer) {
                $packageShortage = $requiredPackagesWithBuffer - $availablePackages;
                
                // Severity: critical if available < 80% of required (without buffer), else warning
                $severity = ($availablePackages < 0.8 * $requiredPackages) ? 'critical' : 'warning';

                // Calculate content amounts for reporting
                $contentPerPackage = (float) $req->content_quantity;
                $availableContent = $availablePackages * $contentPerPackage;
                $requiredContent = $requiredPackages * $contentPerPackage;

                $alerts[] = [
                    'product_variant_id' => $req->product_variant_id,
                    'product_name' => $req->product_name ?? 'Unknown',
                    'current_packages' => $availablePackages,
                    'current_content' => $availableContent,
                    'required_packages' => $requiredPackages,
                    'required_content' => $requiredContent,
                    'required_packages_with_buffer' => $requiredPackagesWithBuffer,
                    'package_shortage' => $packageShortage,
                    'content_unit' => $req->content_unit,
                    'severity' => $severity,
                ];
            }
        }

        return $alerts;
    }

    /**
     * Get stock movement history
     */
    public function getMovementHistory(
        string $branchId,
        string $productVariantId = null,
        int $days = 30
    ): array {
        $fromDate = now()->subDays($days)->toDateString();

        $query = StockMovement::query()
            ->join('inventory', 'stock_movements.inventory_id', '=', 'inventory.id')
            ->where('inventory.branch_id', $branchId)
            ->where('stock_movements.created_at', '>=', $fromDate)
            ->orderBy('stock_movements.created_at', 'desc');

        if ($productVariantId) {
            $query->where('inventory.product_variant_id', $productVariantId);
        }

        return $query->select([
            'stock_movements.*',
            'inventory.product_variant_id'
        ])->get()->toArray();
    }

    /**
     * Get current stock levels for all products in a branch (package-based)
     */
    public function getCurrentStockLevels(string $branchId): array
    {
        return Inventory::query()
            ->where('branch_id', $branchId)
            ->with(['productVariant'])
            ->get()
            ->map(function ($inventory) {
                $contentAvailable = $inventory->getTotalContentAvailable();
                
                return [
                    'id' => $inventory->id,
                    'product_variant_id' => $inventory->product_variant_id,
                    'product_variant' => [
                        'id' => $inventory->productVariant?->id,
                        'name' => $inventory->productVariant->name ?? null,
                        'sku' => $inventory->productVariant->sku ?? null,
                        'content_quantity' => $inventory->productVariant->content_quantity ?? null,
                        'content_unit' => $inventory->productVariant->content_unit ?? null,
                    ],
                    'package_count' => $inventory->package_count,
                    'total_content_available' => $contentAvailable,
                    'content_unit' => $inventory->productVariant->content_unit ?? null,
                    'status' => $inventory->getStockStatus(),
                    'last_updated_at' => $inventory->last_updated_at
                        ? ($inventory->last_updated_at instanceof \DateTimeInterface
                            ? $inventory->last_updated_at->format(\DateTimeInterface::ATOM)
                            : \Illuminate\Support\Carbon::parse($inventory->last_updated_at)->toIso8601String())
                        : null,
                ];
            })
            ->toArray();
    }

    /**
     * Adjust stock (manual adjustment) - package-based
     * 
     * @param string $branchId Branch ID
     * @param string $productVariantId Product variant ID
     * @param int $packageAdjustment Number of packages to add/remove
     * @param string $reason Reason for adjustment
     * @param string $userId User making the adjustment
     */
    public function adjustStock(
        string $branchId,
        string $productVariantId,
        int $packageAdjustment,    // NOW INTEGER ONLY
        string $reason,
        string $userId
    ): void {
        if ($packageAdjustment === 0) {
            throw new \Exception('Adjustment quantity cannot be zero');
        }

        $movementType = $packageAdjustment > 0 ? 'adjustment' : 'wastage';
        
        if ($packageAdjustment < 0) {
            // For negative adjustments, check if we have enough stock
            $inventory = Inventory::query()
                ->where('branch_id', $branchId)
                ->where('product_variant_id', $productVariantId)
                ->first();

            $availablePackages = $inventory?->package_count ?? 0;
            $requiredPackages = abs($packageAdjustment);

            if ($availablePackages < $requiredPackages) {
                throw new \Exception(
                    "Insufficient stock for adjustment. Required: {$requiredPackages} packages, Available: {$availablePackages} packages"
                );
            }
        }

        $this->addStock(
            $branchId,
            $productVariantId,
            $packageAdjustment,
            $movementType,
            $reason,
            'manual_adjustment',
            null,
            $userId
        );
    }
}
