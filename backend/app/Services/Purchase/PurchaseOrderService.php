<?php

declare(strict_types=1);

namespace App\Services\Purchase;

use App\Enums\PurchaseOrderStatus;
use App\Models\ProductVariant;
use App\Models\PurchaseOrder;
use App\Models\PurchaseOrderItem;
use App\Models\Supplier;
use App\Services\Accounting\SupplierLedgerService;
use Illuminate\Support\Facades\DB;

class PurchaseOrderService
{
    public function __construct(
        private SupplierLedgerService $ledgerService
    ) {}

    /**
     * Create a new purchase order
     */
    public function createPurchaseOrder(array $data): PurchaseOrder
    {
        return DB::transaction(function () use ($data) {
            // Generate order number
            $orderNumber = $this->generateOrderNumber($data['branch_id']);

            // Create purchase order
            $purchaseOrder = PurchaseOrder::create([
                'branch_id' => $data['branch_id'],
                'supplier_id' => $data['supplier_id'],
                'order_number' => $orderNumber,
                'order_date' => $data['order_date'],
                'expected_delivery_date' => $data['expected_delivery_date'] ?? null,
                'status' => PurchaseOrderStatus::DRAFT,
                'total_amount' => 0, // Will be calculated from items
                'notes' => $data['notes'] ?? null,
                'created_by' => $data['created_by'],
            ]);

            // Create items
            $totalAmount = 0;
            foreach ($data['items'] as $itemData) {
                $item = PurchaseOrderItem::create([
                    'purchase_order_id' => $purchaseOrder->id,
                    'product_variant_id' => $itemData['product_variant_id'] ?? null,
                    'raw_material_type' => $itemData['raw_material_type'] ?? null,
                    'item_description' => $itemData['item_description'],
                    'quantity_ordered' => $itemData['quantity_ordered'],
                    'unit' => $itemData['unit'],
                    'unit_cost' => $itemData['unit_cost'],
                    'total_cost' => $itemData['quantity_ordered'] * $itemData['unit_cost'],
                    'notes' => $itemData['notes'] ?? null,
                ]);

                $totalAmount += $item->total_cost;
            }

            // Update total amount
            $purchaseOrder->update(['total_amount' => $totalAmount]);

            return $purchaseOrder->load(['items', 'supplier', 'createdBy']);
        });
    }

    /**
     * Update a purchase order
     */
    public function updatePurchaseOrder(PurchaseOrder $purchaseOrder, array $data): PurchaseOrder
    {
        if (! $purchaseOrder->canBeModified()) {
            throw new \Exception('Purchase order cannot be modified in current status');
        }

        return DB::transaction(function () use ($purchaseOrder, $data) {
            // Update basic fields
            $purchaseOrder->update([
                'expected_delivery_date' => $data['expected_delivery_date'] ?? $purchaseOrder->expected_delivery_date,
                'notes' => $data['notes'] ?? $purchaseOrder->notes,
            ]);

            // Update items if provided
            if (isset($data['items'])) {
                // Delete existing items
                $purchaseOrder->items()->delete();

                // Create new items
                $totalAmount = 0;
                foreach ($data['items'] as $itemData) {
                    $item = PurchaseOrderItem::create([
                        'purchase_order_id' => $purchaseOrder->id,
                        'product_variant_id' => $itemData['product_variant_id'] ?? null,
                        'raw_material_type' => $itemData['raw_material_type'] ?? null,
                        'item_description' => $itemData['item_description'],
                        'quantity_ordered' => $itemData['quantity_ordered'],
                        'unit' => $itemData['unit'],
                        'unit_cost' => $itemData['unit_cost'],
                        'total_cost' => $itemData['quantity_ordered'] * $itemData['unit_cost'],
                        'notes' => $itemData['notes'] ?? null,
                    ]);

                    $totalAmount += $item->total_cost;
                }

                // Update total amount
                $purchaseOrder->update(['total_amount' => $totalAmount]);
            }

            return $purchaseOrder->load(['items', 'supplier', 'createdBy']);
        });
    }

    /**
     * Confirm purchase order
     */
    public function confirmPurchaseOrder(PurchaseOrder $purchaseOrder, string $approvedBy): PurchaseOrder
    {
        if (! $purchaseOrder->isDraft()) {
            throw new \Exception('Only draft purchase orders can be confirmed');
        }

        $purchaseOrder->update([
            'status' => 'confirmed',
            'approved_by' => $approvedBy,
            'approved_at' => now(),
            'confirmed_at' => now(),
        ]);

        return $purchaseOrder->load(['items', 'supplier', 'createdBy', 'approvedBy']);
    }

    /**
     * Cancel purchase order
     */
    public function cancelPurchaseOrder(PurchaseOrder $purchaseOrder, ?string $reason = null): PurchaseOrder
    {
        if (! $purchaseOrder->canBeCancelled()) {
            throw new \Exception('Purchase order cannot be cancelled in current status');
        }

        $purchaseOrder->update([
            'status' => 'cancelled',
            'cancelled_at' => now(),
            'notes' => $purchaseOrder->notes."\nCancelled: ".($reason ?? 'No reason provided'),
        ]);

        return $purchaseOrder->load(['items', 'supplier', 'createdBy']);
    }

    /**
     * Update purchase order status based on received quantities
     */
    public function updatePurchaseOrderStatus(PurchaseOrder $purchaseOrder): void
    {
        if ($purchaseOrder->isCancelled()) {
            return;
        }

        $totalOrdered = $purchaseOrder->getTotalQuantityOrdered();
        $totalReceived = $purchaseOrder->getTotalQuantityReceived();

        if ($totalReceived == 0) {
            // Nothing received yet
            return;
        } elseif ($totalReceived >= $totalOrdered) {
            // Fully received
            $purchaseOrder->update(['status' => 'received']);
        } elseif ($purchaseOrder->hasPartiallyReceivedItems()) {
            // Partially received
            $purchaseOrder->update(['status' => 'partial']);
        }
    }

    /**
     * Get purchase order statistics
     *
     * @param string|null $branchId Branch UUID to filter by. When null (Portal or
     *   Business viewing mode), no explicit branch filter is applied and the model's
     *   PortalOwnerContextScope applies the appropriate mode-level filter instead.
     */
    public function getPurchaseOrderStats(?string $branchId, $fromDate = null, $toDate = null): array
    {
        $query = PurchaseOrder::query();
        if ($branchId) {
            $query->where('branch_id', $branchId);
        }

        if ($fromDate) {
            $query->where('order_date', '>=', $fromDate);
        }

        if ($toDate) {
            $query->where('order_date', '<=', $toDate);
        }

        $stats = $query->selectRaw('
            status,
            COUNT(*) as count,
            SUM(total_amount) as total_amount,
            SUM(received_amount) as received_amount
        ')
            ->groupBy('status')
            ->get();

        $summary = [
            'total_orders' => 0,
            'total_amount' => 0,
            'received_amount' => 0,
            'by_status' => [],
        ];

        foreach ($stats as $stat) {
            $summary['total_orders'] += $stat->count;
            $summary['total_amount'] += $stat->total_amount;
            $summary['received_amount'] += $stat->received_amount;
            $summary['by_status'][$stat->status] = [
                'count' => $stat->count,
                'total_amount' => $stat->total_amount,
                'received_amount' => $stat->received_amount,
            ];
        }

        return $summary;
    }

    /**
     * Generate unique order number
     */
    private function generateOrderNumber(string $branchId): string
    {
        $prefix = 'PO';
        $year = date('Y');
        $month = date('m');

        // Get the last order number for this month
        $lastOrder = PurchaseOrder::where('branch_id', $branchId)
            ->where('order_number', 'like', $prefix.$year.$month.'%')
            ->orderBy('order_number', 'desc')
            ->first();

        if ($lastOrder) {
            $lastNumber = (int) substr($lastOrder->order_number, -4);
            $newNumber = $lastNumber + 1;
        } else {
            $newNumber = 1;
        }

        return $prefix.$year.$month.str_pad((string) $newNumber, 4, '0', STR_PAD_LEFT);
    }

    /**
     * Validate purchase order data
     */
    public function validatePurchaseOrderData(array $data, ?string $branchId = null): array
    {
        $errors = [];

        // Validate supplier
        if (! isset($data['supplier_id'])) {
            $errors[] = 'Supplier is required';
        } else {
            $supplier = Supplier::find($data['supplier_id']);
            if (! $supplier) {
                $errors[] = 'Invalid supplier';
            } elseif (! $supplier->is_active) {
                $errors[] = 'Supplier is not active';
            } elseif ($branchId && ! $this->belongsToPoContext($supplier->branch_id, $branchId)) {
                $errors[] = 'Supplier does not belong to this branch';
            }
        }

        // Validate items
        if (! isset($data['items']) || empty($data['items'])) {
            $errors[] = 'At least one item is required';
        } else {
            foreach ($data['items'] as $index => $item) {
                if (! isset($item['item_description']) || empty($item['item_description'])) {
                    $errors[] = 'Item description is required for item '.($index + 1);
                }

                if (! isset($item['quantity_ordered']) || $item['quantity_ordered'] <= 0) {
                    $errors[] = 'Valid quantity is required for item '.($index + 1);
                }

                if (! isset($item['unit_cost']) || $item['unit_cost'] <= 0) {
                    $errors[] = 'Valid unit cost is required for item '.($index + 1);
                }

                if (! isset($item['unit']) || empty($item['unit'])) {
                    $errors[] = 'Unit is required for item '.($index + 1);
                }

                // Product variant must belong to the exact branch when one is selected.
                if (! empty($item['product_variant_id'])) {
                    $product = ProductVariant::find($item['product_variant_id']);
                    if (! $product) {
                        $errors[] = 'Invalid product for item '.($index + 1);
                    } elseif ($branchId && ! $this->belongsToPoContext($product->branch_id, $branchId)) {
                        $errors[] = 'Product does not belong to this branch for item '.($index + 1);
                    }
                }
            }
        }

        return $errors;
    }

    /**
     * Determine whether a supplier/product belongs to the purchase order's branch.
     *
     * A record is valid only when it belongs to the exact branch the purchase
     * order is created for. Records from another branch of the same business are
     * rejected: the purchase order is branch-scoped and its supplier/product
     * dropdowns only ever list records of that exact branch (Decision 1).
     */
    private function belongsToPoContext(?string $recordBranchId, string $branchId): bool
    {
        return $recordBranchId === $branchId;
    }
}
