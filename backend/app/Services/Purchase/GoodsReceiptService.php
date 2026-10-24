<?php

declare(strict_types=1);

namespace App\Services\Purchase;

use App\Models\GoodsReceipt;
use App\Models\GoodsReceiptItem;
use App\Services\Accounting\SupplierLedgerService;
use App\Services\Inventory\StockMovementService;
use Illuminate\Support\Facades\DB;

class GoodsReceiptService
{
    public function __construct(
        private StockMovementService $stockService,
        private SupplierLedgerService $ledgerService
    ) {}

    /**
     * Create a new goods receipt
     */
    public function createGoodsReceipt(array $data): GoodsReceipt
    {
        return DB::transaction(function () use ($data) {
            // Generate receipt number
            $receiptNumber = $this->generateReceiptNumber($data['branch_id']);

            // Create goods receipt
            $goodsReceipt = GoodsReceipt::create([
                'branch_id' => $data['branch_id'],
                'purchase_order_id' => $data['purchase_order_id'] ?? null,
                'supplier_id' => $data['supplier_id'],
                'receipt_number' => $receiptNumber,
                'receipt_date' => $data['receipt_date'],
                'status' => 'pending',
                'total_amount' => 0, // Will be calculated from items
                'notes' => $data['notes'] ?? null,
                'received_by' => $data['received_by'],
            ]);

            // Create items
            $totalAmount = 0;
            foreach ($data['items'] as $itemData) {
                $item = GoodsReceiptItem::create([
                    'goods_receipt_id' => $goodsReceipt->id,
                    'product_variant_id' => $itemData['product_variant_id'] ?? null,
                    'raw_material_type' => $itemData['raw_material_type'] ?? null,
                    'item_description' => $itemData['item_description'],
                    'quantity_received' => $itemData['quantity_received'],
                    'unit' => $itemData['unit'],
                    'unit_cost' => $itemData['unit_cost'],
                    'total_cost' => $itemData['quantity_received'] * $itemData['unit_cost'],
                    'quality_notes' => $itemData['quality_notes'] ?? null,
                    'notes' => $itemData['notes'] ?? null,
                ]);

                $totalAmount += $item->total_cost;
            }

            // Update total amount
            $goodsReceipt->update(['total_amount' => $totalAmount]);

            return $goodsReceipt->load(['items', 'supplier', 'receivedBy']);
        });
    }

    /**
     * Process goods receipt (add to inventory and update purchase orders)
     */
    public function processGoodsReceipt(GoodsReceipt $goodsReceipt): GoodsReceipt
    {
        if (! $goodsReceipt->canBeModified()) {
            throw new \Exception('Goods receipt cannot be processed in current status');
        }

        return DB::transaction(function () use ($goodsReceipt) {
            // Process each item
            foreach ($goodsReceipt->items as $item) {
                if ($item->isBrandedProduct()) {
                    // Add branded product directly to inventory (package-based).
                    // Branded goods are whole packages: reject fractional counts
                    // instead of silently truncating them (audit M3).
                    $quantityReceived = (float) $item->quantity_received;
                    if ($quantityReceived != floor($quantityReceived)) {
                        throw new \Exception(
                            "Branded product quantity must be a whole number of packages, received: {$quantityReceived}"
                        );
                    }
                    $packageCount = (int) $quantityReceived;

                    $this->stockService->addStock(
                        $goodsReceipt->branch_id,
                        $item->product_variant_id,
                        $packageCount,  // INTEGER package count
                        'purchase',
                        'Goods receipt: '.$goodsReceipt->receipt_number,
                        'goods_receipt',
                        $goodsReceipt->id,
                        $goodsReceipt->received_by
                    );
                }
                // Raw materials are processed separately via RawMaterialProcessingService
            }

            // Update purchase order if linked
            if ($goodsReceipt->purchase_order_id) {
                $this->updatePurchaseOrderFromReceipt($goodsReceipt);
            }

            // Record in supplier ledger
            $this->ledgerService->recordPurchase(
                $goodsReceipt->supplier_id,
                $goodsReceipt->id,
                (float) $goodsReceipt->total_amount,
                $goodsReceipt->receipt_date,
                $goodsReceipt->received_by
            );

            // Mark as processed
            $goodsReceipt->update(['status' => 'processed']);

            return $goodsReceipt->load(['items', 'supplier', 'receivedBy']);
        });
    }

    /**
     * Update purchase order based on goods receipt
     */
    private function updatePurchaseOrderFromReceipt(GoodsReceipt $goodsReceipt): void
    {
        $purchaseOrder = $goodsReceipt->purchaseOrder;

        if (! $purchaseOrder) {
            return;
        }

        // Update received quantities in purchase order items
        foreach ($goodsReceipt->items as $receiptItem) {
            if ($receiptItem->isBrandedProduct()) {
                // Find matching purchase order item
                $purchaseOrderItem = $purchaseOrder->items()
                    ->where('product_variant_id', $receiptItem->product_variant_id)
                    ->first();

                if ($purchaseOrderItem) {
                    $newReceivedQuantity = $purchaseOrderItem->quantity_received + $receiptItem->quantity_received;
                    $purchaseOrderItem->update(['quantity_received' => $newReceivedQuantity]);
                }
            }
        }

        // Update received amount
        $newReceivedAmount = $purchaseOrder->received_amount + $goodsReceipt->total_amount;
        $purchaseOrder->update(['received_amount' => $newReceivedAmount]);

        // Update purchase order status
        $purchaseOrderService = app(PurchaseOrderService::class);
        $purchaseOrderService->updatePurchaseOrderStatus($purchaseOrder);
    }

    /**
     * Cancel goods receipt
     */
    public function cancelGoodsReceipt(GoodsReceipt $goodsReceipt, ?string $reason = null): GoodsReceipt
    {
        if (! $goodsReceipt->canBeCancelled()) {
            throw new \Exception('Goods receipt cannot be cancelled in current status');
        }

        $goodsReceipt->update([
            'status' => 'cancelled',
            'notes' => $goodsReceipt->notes."\nCancelled: ".($reason ?? 'No reason provided'),
        ]);

        return $goodsReceipt->load(['items', 'supplier', 'receivedBy']);
    }

    /**
     * Get goods receipt statistics
     *
     * @param string|null $branchId Branch UUID to filter by. When null (Portal or
     *   Business viewing mode), no explicit branch filter is applied and the model's
     *   PortalOwnerContextScope applies the appropriate mode-level filter instead.
     */
    public function getGoodsReceiptStats(?string $branchId, $fromDate = null, $toDate = null): array
    {
        $query = GoodsReceipt::query();
        if ($branchId) {
            $query->where('branch_id', $branchId);
        }

        if ($fromDate) {
            $query->where('receipt_date', '>=', $fromDate);
        }

        if ($toDate) {
            $query->where('receipt_date', '<=', $toDate);
        }

        $stats = $query->selectRaw('
            status,
            COUNT(*) as count,
            SUM(total_amount) as total_amount
        ')
            ->groupBy('status')
            ->get();

        $summary = [
            'total_receipts' => 0,
            'total_amount' => 0,
            'by_status' => [],
        ];

        foreach ($stats as $stat) {
            $summary['total_receipts'] += $stat->count;
            $summary['total_amount'] += $stat->total_amount;
            $summary['by_status'][$stat->status] = [
                'count' => $stat->count,
                'total_amount' => $stat->total_amount,
            ];
        }

        return $summary;
    }

    /**
     * Generate unique receipt number
     */
    private function generateReceiptNumber(string $branchId): string
    {
        $prefix = 'GR';
        $year = date('Y');
        $month = date('m');

        // Get the last receipt number for this month
        $lastReceipt = GoodsReceipt::where('branch_id', $branchId)
            ->where('receipt_number', 'like', $prefix.$year.$month.'%')
            ->orderBy('receipt_number', 'desc')
            ->first();

        if ($lastReceipt) {
            $lastNumber = (int) substr($lastReceipt->receipt_number, -4);
            $newNumber = $lastNumber + 1;
        } else {
            $newNumber = 1;
        }

        return $prefix.$year.$month.str_pad((string) $newNumber, 4, '0', STR_PAD_LEFT);
    }

    /**
     * Reverse a processed goods receipt (for rejected goods)
     * This will reverse inventory movements and ledger entries
     */
    public function reverseGoodsReceipt(GoodsReceipt $goodsReceipt, string $reason, string $reversedBy): GoodsReceipt
    {
        if ($goodsReceipt->status !== 'processed') {
            throw new \Exception('Only processed goods receipts can be reversed');
        }

        return DB::transaction(function () use ($goodsReceipt, $reason, $reversedBy) {
            // Reverse inventory movements for branded products
            foreach ($goodsReceipt->items as $item) {
                if ($item->isBrandedProduct()) {
                    // Reversal mirrors processGoodsReceipt: branded goods are
                    // whole packages, so a fractional count cannot be reversed
                    // 1:1 and must be rejected (audit M3).
                    $quantityReceived = (float) $item->quantity_received;
                    if ($quantityReceived != floor($quantityReceived)) {
                        throw new \Exception(
                            "Branded product quantity must be a whole number of packages, received: {$quantityReceived}"
                        );
                    }
                    $packageCount = (int) $quantityReceived;

                    // Deduct stock (reverse the addition)
                    $this->stockService->addStock(
                        $goodsReceipt->branch_id,
                        $item->product_variant_id,
                        -$packageCount,  // Negative to reverse
                        'purchase_reversal',
                        'Goods receipt reversal: '.$goodsReceipt->receipt_number.' - '.$reason,
                        'goods_receipt_reversal',
                        $goodsReceipt->id,
                        $reversedBy
                    );
                }
            }

            // Reverse ledger entry (create a credit note entry)
            $this->ledgerService->recordCreditNote(
                $goodsReceipt->supplier_id,
                $goodsReceipt->id,
                (float) $goodsReceipt->total_amount,
                'GR Reversal: '.$reason,
                now(),
                $reversedBy
            );

            // Update GR status
            $goodsReceipt->update([
                'status' => 'reversed',
                'notes' => $goodsReceipt->notes."\n\nReversed on ".now()->format('Y-m-d H:i:s').
                          "\nReason: ".$reason.
                          "\nReversed by: ".$reversedBy,
            ]);

            // If linked to PO, update PO status
            if ($goodsReceipt->purchase_order_id) {
                $this->reverseUpdatePurchaseOrder($goodsReceipt);
            }

            return $goodsReceipt->load(['items', 'supplier', 'receivedBy']);
        });
    }

    /**
     * Reverse update purchase order after GR reversal
     */
    private function reverseUpdatePurchaseOrder(GoodsReceipt $goodsReceipt): void
    {
        $purchaseOrder = $goodsReceipt->purchaseOrder;

        if (! $purchaseOrder) {
            return;
        }

        // Reverse received quantities in purchase order items
        foreach ($goodsReceipt->items as $receiptItem) {
            if ($receiptItem->isBrandedProduct()) {
                $purchaseOrderItem = $purchaseOrder->items()
                    ->where('product_variant_id', $receiptItem->product_variant_id)
                    ->first();

                if ($purchaseOrderItem) {
                    $newReceivedQuantity = max(0, $purchaseOrderItem->quantity_received - $receiptItem->quantity_received);
                    $purchaseOrderItem->update(['quantity_received' => $newReceivedQuantity]);
                }
            }
        }

        // Update received amount
        $newReceivedAmount = max(0, $purchaseOrder->received_amount - $goodsReceipt->total_amount);
        $purchaseOrder->update(['received_amount' => $newReceivedAmount]);

        // Recalculate PO status
        $purchaseOrderService = app(PurchaseOrderService::class);
        $purchaseOrderService->updatePurchaseOrderStatus($purchaseOrder);
    }

    /**
     * Get PO-GR matching analysis for a goods receipt
     */
    public function getMatchingAnalysis(GoodsReceipt $goodsReceipt): array
    {
        $purchaseOrder = $goodsReceipt->purchaseOrder;

        if (! $purchaseOrder) {
            return [
                'has_po' => false,
                'matching_status' => 'no_po',
                'message' => 'This goods receipt is not linked to a purchase order (direct receipt)',
            ];
        }

        $poItems = $purchaseOrder->items->keyBy('product_variant_id');
        $grItems = $goodsReceipt->items->keyBy('product_variant_id');

        $itemMatches = [];
        $totalVariance = 0;
        $hasQuantityMismatch = false;
        $hasPriceMismatch = false;
        $hasUnmatchedItems = false;

        // Check all GR items against PO items
        foreach ($goodsReceipt->items as $grItem) {
            $poItem = $poItems->get($grItem->product_variant_id);

            if (! $poItem) {
                // Item not in PO
                $itemMatches[] = [
                    'item_description' => $grItem->item_description,
                    'product_variant_id' => $grItem->product_variant_id,
                    'gr_quantity' => (float) $grItem->quantity_received,
                    'po_quantity' => 0,
                    'gr_unit_cost' => (float) $grItem->unit_cost,
                    'po_unit_cost' => 0,
                    'quantity_variance' => (float) $grItem->quantity_received,
                    'price_variance' => 0,
                    'status' => 'not_in_po',
                ];
                $hasUnmatchedItems = true;

                continue;
            }

            $quantityVariance = $grItem->quantity_received - $poItem->quantity_ordered;
            $priceVariance = $grItem->unit_cost - $poItem->unit_cost;
            $priceVariancePercent = $poItem->unit_cost > 0
                ? round(($priceVariance / $poItem->unit_cost) * 100, 2)
                : 0;

            $itemStatus = 'matched';
            if (abs($quantityVariance) > 0.001) {
                $itemStatus = $quantityVariance > 0 ? 'over_received' : 'under_received';
                $hasQuantityMismatch = true;
            }
            if (abs($priceVariancePercent) > 5) { // 5% tolerance
                $hasPriceMismatch = true;
                if ($itemStatus === 'matched') {
                    $itemStatus = 'price_variance';
                }
            }

            $totalVariance += abs($quantityVariance * $grItem->unit_cost);

            $itemMatches[] = [
                'item_description' => $grItem->item_description,
                'product_variant_id' => $grItem->product_variant_id,
                'gr_quantity' => (float) $grItem->quantity_received,
                'po_quantity' => (float) $poItem->quantity_ordered,
                'gr_unit_cost' => (float) $grItem->unit_cost,
                'po_unit_cost' => (float) $poItem->unit_cost,
                'quantity_variance' => (float) $quantityVariance,
                'price_variance' => (float) $priceVariance,
                'price_variance_percent' => $priceVariancePercent,
                'status' => $itemStatus,
            ];
        }

        // Check for PO items not in GR
        foreach ($purchaseOrder->items as $poItem) {
            $grItem = $grItems->get($poItem->product_variant_id);
            if (! $grItem) {
                $itemMatches[] = [
                    'item_description' => $poItem->item_description,
                    'product_variant_id' => $poItem->product_variant_id,
                    'gr_quantity' => 0,
                    'po_quantity' => (float) $poItem->quantity_ordered,
                    'gr_unit_cost' => 0,
                    'po_unit_cost' => (float) $poItem->unit_cost,
                    'quantity_variance' => -(float) $poItem->quantity_ordered,
                    'price_variance' => 0,
                    'status' => 'not_received',
                ];
                $hasUnmatchedItems = true;
            }
        }

        // Calculate overall amounts
        $poTotal = (float) $purchaseOrder->total_amount;
        $grTotal = (float) $goodsReceipt->total_amount;
        $amountVariance = $grTotal - $poTotal;
        $amountVariancePercent = $poTotal > 0 ? round(($amountVariance / $poTotal) * 100, 2) : 0;

        // Determine overall matching status
        $matchingStatus = 'matched';
        if ($hasUnmatchedItems) {
            $matchingStatus = 'partial_match';
        } elseif ($hasQuantityMismatch && $hasPriceMismatch) {
            $matchingStatus = 'quantity_and_price_mismatch';
        } elseif ($hasQuantityMismatch) {
            $matchingStatus = 'quantity_mismatch';
        } elseif ($hasPriceMismatch) {
            $matchingStatus = 'price_mismatch';
        }

        return [
            'has_po' => true,
            'purchase_order' => [
                'id' => $purchaseOrder->id,
                'order_number' => $purchaseOrder->order_number,
                'order_date' => $purchaseOrder->order_date->format('Y-m-d'),
                'total_amount' => $poTotal,
            ],
            'goods_receipt' => [
                'id' => $goodsReceipt->id,
                'receipt_number' => $goodsReceipt->receipt_number,
                'receipt_date' => $goodsReceipt->receipt_date->format('Y-m-d'),
                'total_amount' => $grTotal,
            ],
            'matching_status' => $matchingStatus,
            'summary' => [
                'po_total' => $poTotal,
                'gr_total' => $grTotal,
                'amount_variance' => $amountVariance,
                'amount_variance_percent' => $amountVariancePercent,
                'has_quantity_mismatch' => $hasQuantityMismatch,
                'has_price_mismatch' => $hasPriceMismatch,
                'has_unmatched_items' => $hasUnmatchedItems,
            ],
            'item_matches' => $itemMatches,
        ];
    }

    /**
     * Validate goods receipt data
     */
    public function validateGoodsReceiptData(array $data): array
    {
        $errors = [];

        // Validate supplier
        if (! isset($data['supplier_id'])) {
            $errors[] = 'Supplier is required';
        }

        // Validate items
        if (! isset($data['items']) || empty($data['items'])) {
            $errors[] = 'At least one item is required';
        } else {
            foreach ($data['items'] as $index => $item) {
                if (! isset($item['item_description']) || empty($item['item_description'])) {
                    $errors[] = 'Item description is required for item '.($index + 1);
                }

                if (! isset($item['quantity_received']) || $item['quantity_received'] <= 0) {
                    $errors[] = 'Valid quantity is required for item '.($index + 1);
                }

                if (! isset($item['unit_cost']) || $item['unit_cost'] <= 0) {
                    $errors[] = 'Valid unit cost is required for item '.($index + 1);
                }

                if (! isset($item['unit']) || empty($item['unit'])) {
                    $errors[] = 'Unit is required for item '.($index + 1);
                }
            }
        }

        return $errors;
    }
}
