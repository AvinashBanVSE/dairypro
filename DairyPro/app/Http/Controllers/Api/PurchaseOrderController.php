<?php

namespace App\Http\Controllers\Api;

use App\Enums\PurchaseOrderStatus;
use App\Http\Controllers\Controller;
use App\Http\Traits\ApiResponse;
use App\Http\Resources\PurchaseOrderResource;
use App\Models\PurchaseOrder;
use App\Services\Purchase\PurchaseOrderService;
use App\Traits\ValidateBranchContext;
use Illuminate\Http\Request;
use Illuminate\Http\JsonResponse;

class PurchaseOrderController extends Controller
{
    use ApiResponse, ValidateBranchContext;

    public function __construct(
        private PurchaseOrderService $purchaseOrderService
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
     * Display a listing of purchase orders
     */
    public function index(Request $request): JsonResponse
    {
        $request->validate([
            'supplier_id' => 'sometimes|uuid|exists:suppliers,id',
            'status' => 'sometimes|in:draft,sent,confirmed,partial,received,cancelled',
            'from_date' => 'sometimes|date',
            'to_date' => 'sometimes|date|after_or_equal:from_date',
            'per_page' => 'sometimes|integer|min:1|max:100',
        ]);

        $branchId = $this->getBranchId($request);
        $query = PurchaseOrder::query()
            ->where('branch_id', $branchId)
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
        // Validate branch context is set
        $this->validateBranchContextRequired($request);
        
        $request->validate([
            'supplier_id' => 'required|uuid|exists:suppliers,id',
            'order_date' => 'required|date',
            'expected_delivery_date' => 'nullable|date|after_or_equal:order_date',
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
        $validationErrors = $this->purchaseOrderService->validatePurchaseOrderData($request->all());
        if (!empty($validationErrors)) {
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
                'Failed to create purchase order: ' . $e->getMessage(),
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
            'expected_delivery_date' => 'nullable|date|after_or_equal:order_date',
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

        try {
            $purchaseOrder = $this->purchaseOrderService->updatePurchaseOrder($purchaseOrder, $request->all());

            return $this->successResponse(
                new PurchaseOrderResource($purchaseOrder),
                'Purchase order updated successfully'
            );

        } catch (\Exception $e) {
            return $this->errorResponse(
                'Failed to update purchase order: ' . $e->getMessage(),
                400
            );
        }
    }

    /**
     * Send purchase order to supplier
     */
    public function send(Request $request, PurchaseOrder $purchaseOrder): JsonResponse
    {
        $this->authorize('update', $purchaseOrder);

        try {
            $purchaseOrder = $this->purchaseOrderService->sendPurchaseOrder($purchaseOrder);

            return $this->successResponse(
                new PurchaseOrderResource($purchaseOrder),
                'Purchase order sent successfully'
            );

        } catch (\Exception $e) {
            return $this->errorResponse(
                'Failed to send purchase order: ' . $e->getMessage(),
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
                'Failed to confirm purchase order: ' . $e->getMessage(),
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
                'Failed to cancel purchase order: ' . $e->getMessage(),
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

        if (!$purchaseOrder->isDraft()) {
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
     * @param PurchaseOrder $purchaseOrder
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
            'branch.business'
        ]);
        
        // Generate PDF using Spatie Laravel PDF
        $pdf = \Spatie\LaravelPdf\Facades\Pdf::view('pdf.purchase-order', [
            'purchaseOrder' => $purchaseOrder,
        ])
        ->format('a4')
        ->name("PO-{$purchaseOrder->po_number}.pdf")
        ->margins(10, 10, 10, 10);
        
        // Return PDF for download
        return $pdf->download();
    }
}
