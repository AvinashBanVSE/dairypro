<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Resources\GoodsReceiptResource;
use App\Http\Traits\ApiResponse;
use App\Models\GoodsReceipt;
use App\Services\Purchase\GoodsReceiptService;
use App\Traits\ValidateBranchContext;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class GoodsReceiptController extends Controller
{
    use ApiResponse, ValidateBranchContext;

    public function __construct(
        private GoodsReceiptService $goodsReceiptService
    ) {}

    /**
     * Display a listing of goods receipts
     */
    public function index(Request $request): JsonResponse
    {
        $request->validate([
            'supplier_id' => 'sometimes|uuid|exists:suppliers,id',
            'status' => 'sometimes|in:pending,processed,cancelled,reversed',
            'from_date' => 'sometimes|date',
            'to_date' => 'sometimes|date|after_or_equal:from_date',
            'per_page' => 'sometimes|integer|min:1|max:100',
        ]);

        $branchId = $this->getBranchId($request);
        $query = $this->withBranchScope(GoodsReceipt::query(), $branchId)
            ->with(['supplier', 'receivedBy', 'items', 'purchaseOrder']);

        // Apply filters
        if ($request->has('supplier_id')) {
            $query->where('supplier_id', $request->supplier_id);
        }

        if ($request->has('status')) {
            $query->where('status', $request->status);
        }

        if ($request->has('from_date')) {
            $query->where('receipt_date', '>=', $request->from_date);
        }

        if ($request->has('to_date')) {
            $query->where('receipt_date', '<=', $request->to_date);
        }

        $goodsReceipts = $query->orderBy('receipt_date', 'desc')
            ->orderBy('created_at', 'desc')
            ->paginate($request->get('per_page', 20));

        return $this->successResponse(
            GoodsReceiptResource::collection($goodsReceipts)->response()->getData(true)
        );
    }

    /**
     * Store a newly created goods receipt
     */
    public function store(Request $request): JsonResponse
    {
        // Validate branch context is set
        $this->validateBranchContextRequired($request);

        $request->validate([
            'supplier_id' => 'required|uuid|exists:suppliers,id',
            'purchase_order_id' => 'nullable|uuid|exists:purchase_orders,id',
            'receipt_date' => 'required|date',
            'notes' => 'nullable|string',
            'items' => 'required|array|min:1',
            'items.*.product_variant_id' => 'nullable|uuid|exists:product_variants,id',
            'items.*.raw_material_type' => 'nullable|string|max:100',
            'items.*.item_description' => 'required|string|max:255',
            'items.*.quantity_received' => 'required|numeric|min:0.001',
            'items.*.unit' => 'required|string|max:50',
            'items.*.unit_cost' => 'required|numeric|min:0.01',
            'items.*.quality_notes' => 'nullable|string',
            'items.*.notes' => 'nullable|string',
        ]);

        $user = $request->user();
        $branchId = $this->getBranchId($request);

        // Validate goods receipt data
        $validationErrors = $this->goodsReceiptService->validateGoodsReceiptData($request->all());
        if (! empty($validationErrors)) {
            return $this->errorResponse('Validation failed', 400, ['errors' => $validationErrors]);
        }

        try {
            $goodsReceipt = $this->goodsReceiptService->createGoodsReceipt([
                'branch_id' => $branchId,
                'supplier_id' => $request->supplier_id,
                'purchase_order_id' => $request->purchase_order_id,
                'receipt_date' => $request->receipt_date,
                'notes' => $request->notes,
                'items' => $request->items,
                'received_by' => $user->id,
            ]);

            return $this->createdResponse(
                new GoodsReceiptResource($goodsReceipt),
                'Goods receipt created successfully'
            );

        } catch (\Exception $e) {
            return $this->errorResponse(
                'Failed to create goods receipt: '.$e->getMessage(),
                400
            );
        }
    }

    /**
     * Store a goods receipt AND process it in one transaction.
     *
     * The UI treats a receipt as a single atomic action: fill the table, submit,
     * done. This endpoint creates the GR, moves branded-product stock into
     * inventory, updates the linked PO received quantities/status, and records
     * the supplier-ledger entry — all in one DB transaction.
     *
     * Items may include `quantity_received = 0` (declared "not received yet");
     * those are silently dropped and contribute nothing to stock or ledger.
     * Only items with `quantity_received > 0` count toward `total_amount`.
     */
    public function storeAndProcess(Request $request): JsonResponse
    {
        $this->validateBranchContextRequired($request);

        $request->validate([
            'supplier_id' => 'required|uuid|exists:suppliers,id',
            'purchase_order_id' => 'nullable|uuid|exists:purchase_orders,id',
            'receipt_date' => 'required|date',
            'notes' => 'nullable|string',
            'items' => 'required|array|min:1',
            'items.*.product_variant_id' => 'nullable|uuid|exists:product_variants,id',
            'items.*.raw_material_type' => 'nullable|string|max:100',
            'items.*.item_description' => 'required|string|max:255',
            'items.*.quantity_received' => 'required|numeric|min:0',
            'items.*.unit' => 'sometimes|string|max:50',
            'items.*.unit_cost' => 'sometimes|numeric|min:0.01',
            'items.*.quality_notes' => 'nullable|string',
            'items.*.notes' => 'nullable|string',
        ]);

        $user = $request->user();
        $branchId = $this->getBranchId($request);

        $validationErrors = $this->goodsReceiptService->validateGoodsReceiptData($request->all());
        if (! empty($validationErrors)) {
            return $this->errorResponse('Validation failed', 400, ['errors' => $validationErrors]);
        }

        try {
            $goodsReceipt = $this->goodsReceiptService->createAndProcessGoodsReceipt([
                'branch_id' => $branchId,
                'supplier_id' => $request->supplier_id,
                'purchase_order_id' => $request->purchase_order_id,
                'receipt_date' => $request->receipt_date,
                'notes' => $request->notes,
                'items' => $request->items,
                'received_by' => $user->id,
            ]);

            return $this->createdResponse(
                new GoodsReceiptResource($goodsReceipt),
                'Goods receipt recorded and inventory updated'
            );
        } catch (\Exception $e) {
            return $this->errorResponse(
                'Failed to record goods receipt: '.$e->getMessage(),
                400
            );
        }
    }

    /**
     * List pending purchase orders in the current branch context.
     *
     * Used by the Goods Receipt form to populate the PO picker. Only POs that
     * still have an open receiving window are returned: draft / sent /
     * confirmed / partial. Cancelled and fully-received POs are excluded.
     *
     * Each item includes its loaded supplier and items (with product variants)
     * so the frontend can render a PO summary and pre-fill receiving rows.
     */
    public function pendingPurchaseOrders(Request $request): JsonResponse
    {
        $branchId = $this->getBranchId($request);
        $poOrders = $this->goodsReceiptService->getPendingPurchaseOrders($branchId);

        return $this->successResponse(
            \App\Http\Resources\PurchaseOrderResource::collection($poOrders)->response()->getData(true)
        );
    }

    /**
     * Display the specified goods receipt
     */
    public function show(GoodsReceipt $goodsReceipt): JsonResponse
    {
        $this->authorize('view', $goodsReceipt);

        return $this->successResponse(
            new GoodsReceiptResource($goodsReceipt->load(['supplier', 'receivedBy', 'items.productVariant', 'purchaseOrder']))
        );
    }

    /**
     * Update the specified goods receipt
     */
    public function update(Request $request, GoodsReceipt $goodsReceipt): JsonResponse
    {
        $this->authorize('update', $goodsReceipt);

        $request->validate([
            'receipt_date' => 'sometimes|date',
            'notes' => 'nullable|string',
        ]);

        if (! $goodsReceipt->canBeModified()) {
            return $this->errorResponse(
                'Goods receipt cannot be modified in current status',
                400
            );
        }

        $goodsReceipt->update($request->only(['receipt_date', 'notes']));

        return $this->successResponse(
            new GoodsReceiptResource($goodsReceipt->load(['supplier', 'receivedBy', 'items.productVariant', 'purchaseOrder'])),
            'Goods receipt updated successfully'
        );
    }

    /**
     * Process goods receipt
     */
    public function process(GoodsReceipt $goodsReceipt): JsonResponse
    {
        $this->authorize('update', $goodsReceipt);

        try {
            $goodsReceipt = $this->goodsReceiptService->processGoodsReceipt($goodsReceipt);

            return $this->successResponse(
                new GoodsReceiptResource($goodsReceipt),
                'Goods receipt processed successfully'
            );

        } catch (\Exception $e) {
            return $this->errorResponse(
                'Failed to process goods receipt: '.$e->getMessage(),
                400
            );
        }
    }

    /**
     * Cancel goods receipt
     */
    public function cancel(Request $request, GoodsReceipt $goodsReceipt): JsonResponse
    {
        $this->authorize('update', $goodsReceipt);

        $request->validate([
            'reason' => 'nullable|string|max:500',
        ]);

        try {
            $goodsReceipt = $this->goodsReceiptService->cancelGoodsReceipt($goodsReceipt, $request->reason);

            return $this->successResponse(
                new GoodsReceiptResource($goodsReceipt),
                'Goods receipt cancelled successfully'
            );

        } catch (\Exception $e) {
            return $this->errorResponse(
                'Failed to cancel goods receipt: '.$e->getMessage(),
                400
            );
        }
    }

    /**
     * Remove the specified goods receipt
     */
    public function destroy(GoodsReceipt $goodsReceipt): JsonResponse
    {
        $this->authorize('delete', $goodsReceipt);

        if (! $goodsReceipt->isPending()) {
            return $this->errorResponse(
                'Only pending goods receipts can be deleted',
                400
            );
        }

        $goodsReceipt->delete();

        return $this->successResponse(null, 'Goods receipt deleted successfully');
    }

    /**
     * Get goods receipt statistics
     */
    public function statistics(Request $request): JsonResponse
    {
        $branchId = $this->getBranchId($request);
        $fromDate = $request->from_date ? \Carbon\Carbon::parse($request->from_date) : null;
        $toDate = $request->to_date ? \Carbon\Carbon::parse($request->to_date) : null;

        $stats = $this->goodsReceiptService->getGoodsReceiptStats($branchId, $fromDate, $toDate);

        return $this->successResponse($stats);
    }

    /**
     * Reverse a processed goods receipt (for rejected goods)
     */
    public function reverse(Request $request, GoodsReceipt $goodsReceipt): JsonResponse
    {
        $this->authorize('update', $goodsReceipt);

        $request->validate([
            'reason' => 'required|string|min:10|max:500',
        ]);

        try {
            $user = $request->user();
            $goodsReceipt = $this->goodsReceiptService->reverseGoodsReceipt(
                $goodsReceipt,
                $request->reason,
                $user->id
            );

            return $this->successResponse(
                new GoodsReceiptResource($goodsReceipt),
                'Goods receipt reversed successfully. Inventory and ledger entries have been updated.'
            );

        } catch (\Exception $e) {
            return $this->errorResponse(
                'Failed to reverse goods receipt: '.$e->getMessage(),
                400
            );
        }
    }

    /**
     * Get PO-GR matching analysis for a goods receipt
     */
    public function matching(GoodsReceipt $goodsReceipt): JsonResponse
    {
        $this->authorize('view', $goodsReceipt);

        // Load relationships for matching analysis
        $goodsReceipt->load(['items.productVariant', 'purchaseOrder.items']);

        $matchingAnalysis = $this->goodsReceiptService->getMatchingAnalysis($goodsReceipt);

        return $this->successResponse($matchingAnalysis);
    }
}
