<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Resources\PurchaseOrderResource;
use App\Http\Traits\ApiResponse;
use App\Models\PurchaseOrder;
use App\Services\Purchase\PurchaseOrderService;
use App\Traits\ValidateBranchContext;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class PurchaseOrderController extends Controller
{
    use ApiResponse, ValidateBranchContext;

    public function __construct(
        private PurchaseOrderService $purchaseOrderService
    ) {}

    /**
     * Display a listing of purchase orders
     */
    public function index(Request $request): JsonResponse
    {
        $request->validate([
            'supplier_id' => 'sometimes|uuid|exists:suppliers,id',
            'status' => 'sometimes|in:draft,confirmed,partial,received,cancelled',
            'from_date' => 'sometimes|date',
            'to_date' => 'sometimes|date|after_or_equal:from_date',
            'per_page' => 'sometimes|integer|min:1|max:100',
        ]);

        $branchId = $this->getBranchId($request);
        $query = $this->withBranchScope(PurchaseOrder::query(), $branchId)
            ->with(['supplier', 'createdBy', 'approvedBy', 'items']);

        // Apply filters
        if ($request->has('supplier_id')) {
            $query->where('supplier_id', $request->supplier_id);
        }

        if ($request->has('status')) {
            $query->where('status', $request->status);
        }

        if ($request->has('from_date')) {
            $query->where('order_date', '>=', $request->from_date);
        }

        if ($request->has('to_date')) {
            $query->where('order_date', '<=', $request->to_date);
        }

        $purchaseOrders = $query->orderBy('order_date', 'desc')
            ->orderBy('created_at', 'desc')
            ->paginate($request->get('per_page', 20));

        return $this->successResponse(
            PurchaseOrderResource::collection($purchaseOrders)->response()->getData(true)
        );
    }

    /**
     * Store a newly created purchase order
     */
    public function store(Request $request): JsonResponse
    {
        // Verify the user may create purchase orders.
        $this->authorize('create', PurchaseOrder::class);

        // Validate branch context is set
        $this->validateBranchContextRequired($request);

        $request->validate([
            'supplier_id' => 'required|uuid|exists:suppliers,id',
            'order_date' => 'required|date|after_or_equal:today',
            'expected_delivery_date' => 'nullable|date|after_or_equal:order_date|after_or_equal:today',
            'notes' => 'nullable|string',
            'items' => 'required|array|min:1',
            'items.*.product_variant_id' => 'nullable|uuid|exists:product_variants,id',
            'items.*.raw_material_type' => 'nullable|string|max:100',
            'items.*.item_description' => 'required|string|max:255',
            'items.*.quantity_ordered' => 'required|numeric|min:0.001',
            'items.*.unit' => 'required|string|max:50',
            'items.*.unit_cost' => 'required|numeric|min:0.01',
            'items.*.notes' => 'nullable|string',
        ]);

        $user = $request->user();
        $branchId = $this->getBranchId($request);

        // Validate purchase order data
        $validationErrors = $this->purchaseOrderService->validatePurchaseOrderData($request->all(), $branchId);
        if (! empty($validationErrors)) {
            return $this->errorResponse('Validation failed', 400, ['errors' => $validationErrors]);
        }

        try {
            $purchaseOrder = $this->purchaseOrderService->createPurchaseOrder([
                'branch_id' => $branchId,
                'supplier_id' => $request->supplier_id,
                'order_date' => $request->order_date,
                'expected_delivery_date' => $request->expected_delivery_date,
                'notes' => $request->notes,
                'items' => $request->items,
                'created_by' => $user->id,
            ]);

            return $this->createdResponse(
                new PurchaseOrderResource($purchaseOrder),
                'Purchase order created successfully'
            );

        } catch (\Exception $e) {
            return $this->errorResponse(
                'Failed to create purchase order: '.$e->getMessage(),
                400
            );
        }
    }

    /**
     * Display the specified purchase order
     */
    public function show(PurchaseOrder $purchaseOrder): JsonResponse
    {
        $this->authorize('view', $purchaseOrder);

        return $this->successResponse(
            new PurchaseOrderResource($purchaseOrder->load(['supplier', 'createdBy', 'approvedBy', 'items.productVariant']))
        );
    }

    /**
     * Update the specified purchase order
     */
    public function update(Request $request, PurchaseOrder $purchaseOrder): JsonResponse
    {
        $this->authorize('update', $purchaseOrder);

        $request->validate([
            'expected_delivery_date' => 'nullable|date',
            'notes' => 'nullable|string',
            'items' => 'sometimes|array|min:1',
            'items.*.product_variant_id' => 'nullable|uuid|exists:product_variants,id',
            'items.*.raw_material_type' => 'nullable|string|max:100',
            'items.*.item_description' => 'required|string|max:255',
            'items.*.quantity_ordered' => 'required|numeric|min:0.001',
            'items.*.unit' => 'required|string|max:50',
            'items.*.unit_cost' => 'required|numeric|min:0.01',
            'items.*.notes' => 'nullable|string',
        ]);

        // Enforce date rules on the value being set, while preserving legitimate
        // historical values already stored on the purchase order (rule 6).
        if ($request->filled('expected_delivery_date')) {
            $newDeliveryDate = $request->expected_delivery_date;
            $existingDeliveryDate = $purchaseOrder->expected_delivery_date?->toDateString();

            // Rule 3: expected delivery date must not be earlier than order date.
            if ($purchaseOrder->order_date && $newDeliveryDate < $purchaseOrder->order_date->toDateString()) {
                return $this->errorResponse(
                    'Expected delivery date cannot be before order date',
                    422,
                    ['expected_delivery_date' => ['Expected delivery date cannot be before order date']]
                );
            }

            // Rule 2: a newly-set delivery date must not be earlier than today. An
            // unchanged historical value already on the order is preserved (rule 6).
            $today = date('Y-m-d');
            if ($newDeliveryDate < $today && $newDeliveryDate !== $existingDeliveryDate) {
                return $this->errorResponse(
                    'Expected delivery date cannot be earlier than today',
                    422,
                    ['expected_delivery_date' => ['Expected delivery date cannot be earlier than today']]
                );
            }
        }

        // Items are fully replaced on update; validate that each selected product
        // belongs to the purchase order's branch or business context.
        if ($request->has('items') && $purchaseOrder->branch_id) {
            $itemValidationErrors = $this->purchaseOrderService->validatePurchaseOrderData(
                ['supplier_id' => $purchaseOrder->supplier_id, 'items' => $request->items],
                $purchaseOrder->branch_id
            );
            if (! empty($itemValidationErrors)) {
                return $this->errorResponse('Validation failed', 400, ['errors' => $itemValidationErrors]);
            }
        }

        try {
            $purchaseOrder = $this->purchaseOrderService->updatePurchaseOrder($purchaseOrder, $request->all());

            return $this->successResponse(
                new PurchaseOrderResource($purchaseOrder),
                'Purchase order updated successfully'
            );

        } catch (\Exception $e) {
            return $this->errorResponse(
                'Failed to update purchase order: '.$e->getMessage(),
                400
            );
        }
    }

    /**
     * Confirm purchase order
     */
    public function confirm(Request $request, PurchaseOrder $purchaseOrder): JsonResponse
    {
        $this->authorize('update', $purchaseOrder);

        try {
            $purchaseOrder = $this->purchaseOrderService->confirmPurchaseOrder($purchaseOrder, $request->user()->id);

            return $this->successResponse(
                new PurchaseOrderResource($purchaseOrder),
                'Purchase order confirmed successfully'
            );

        } catch (\Exception $e) {
            return $this->errorResponse(
                'Failed to confirm purchase order: '.$e->getMessage(),
                400
            );
        }
    }

    /**
     * Cancel purchase order
     */
    public function cancel(Request $request, PurchaseOrder $purchaseOrder): JsonResponse
    {
        $this->authorize('update', $purchaseOrder);

        $request->validate([
            'reason' => 'nullable|string|max:500',
        ]);

        try {
            $purchaseOrder = $this->purchaseOrderService->cancelPurchaseOrder($purchaseOrder, $request->reason);

            return $this->successResponse(
                new PurchaseOrderResource($purchaseOrder),
                'Purchase order cancelled successfully'
            );

        } catch (\Exception $e) {
            return $this->errorResponse(
                'Failed to cancel purchase order: '.$e->getMessage(),
                400
            );
        }
    }

    /**
     * Remove the specified purchase order
     */
    public function destroy(PurchaseOrder $purchaseOrder): JsonResponse
    {
        $this->authorize('delete', $purchaseOrder);

        if (! $purchaseOrder->isDraft()) {
            return $this->errorResponse(
                'Only draft purchase orders can be deleted',
                400
            );
        }

        $purchaseOrder->delete();

        return $this->successResponse(null, 'Purchase order deleted successfully');
    }

    /**
     * Get purchase order statistics
     */
    public function statistics(Request $request): JsonResponse
    {
        $branchId = $this->getBranchId($request);
        $fromDate = $request->from_date ? \Carbon\Carbon::parse($request->from_date) : null;
        $toDate = $request->to_date ? \Carbon\Carbon::parse($request->to_date) : null;

        $stats = $this->purchaseOrderService->getPurchaseOrderStats($branchId, $fromDate, $toDate);

        return $this->successResponse($stats);
    }

    /**
     * Generate PDF for purchase order
     *
     * Generates a professional PDF document for the purchase order with all details.
     * Uses spatie/laravel-pdf package for PDF generation.
     *
     * @return \Symfony\Component\HttpFoundation\Response
     */
    public function pdf(PurchaseOrder $purchaseOrder)
    {
        // Authorize access to this purchase order
        $this->authorize('view', $purchaseOrder);

        // Load relationships needed for PDF
        $purchaseOrder->load([
            'items.productVariant.subcategory.category',
            'supplier',
            'branch.business',
        ]);

        // Generate PDF using Spatie Laravel PDF
        $pdf = \Spatie\LaravelPdf\Facades\Pdf::view('pdfs.purchase-order', [
            'purchaseOrder' => $purchaseOrder,
        ])
            ->format('a4')
            ->name("PO-{$purchaseOrder->order_number}.pdf")
            ->margins(10, 10, 10, 10);

        // Return PDF for download
        return $pdf->download();
    }
}
