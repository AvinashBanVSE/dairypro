<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Traits\ApiResponse;
use App\Http\Resources\SupplierPaymentResource;
use App\Models\SupplierPayment;
use App\Services\Accounting\SupplierLedgerService;
use App\Traits\ValidateBranchContext;
use Illuminate\Http\Request;
use Illuminate\Http\JsonResponse;

class SupplierPaymentController extends Controller
{
    use ApiResponse, ValidateBranchContext;

    public function __construct(
        private SupplierLedgerService $supplierLedgerService
    ) {}

    /**
     * Display a listing of supplier payments
     */
    public function index(Request $request): JsonResponse
    {
        $request->validate([
            'supplier_id' => 'sometimes|uuid|exists:suppliers,id',
            'payment_method' => 'sometimes|in:cash,upi,card,cheque,bank_transfer',
            'from_date' => 'sometimes|date',
            'to_date' => 'sometimes|date|after_or_equal:from_date',
            'per_page' => 'sometimes|integer|min:1|max:100',
        ]);

        $user = $request->user();
        $branchId = $this->getBranchId($request);
        $query = SupplierPayment::query()
            ->where('branch_id', $branchId)
            ->with(['supplier', 'paidBy']);

        // Apply filters
        if ($request->has('supplier_id')) {
            $query->where('supplier_id', $request->supplier_id);
        }

        if ($request->has('payment_method')) {
            $query->where('payment_method', $request->payment_method);
        }

        if ($request->has('from_date')) {
            $query->where('payment_date', '>=', $request->from_date);
        }

        if ($request->has('to_date')) {
            $query->where('payment_date', '<=', $request->to_date);
        }

        $payments = $query->orderBy('payment_date', 'desc')
                         ->orderBy('created_at', 'desc')
                         ->paginate($request->get('per_page', 20));

        return $this->successResponse(
            SupplierPaymentResource::collection($payments)->response()->getData(true)
        );
    }

    /**
     * Store a newly created supplier payment
     */
    public function store(Request $request): JsonResponse
    {
        // Validate branch context is set
        $this->validateBranchContextRequired($request);
        
        $request->validate([
            'supplier_id' => 'required|uuid|exists:suppliers,id',
            'payment_date' => 'required|date',
            'amount' => 'required|numeric|min:0.01',
            'payment_method' => 'required|in:cash,upi,card,cheque,bank_transfer',
            'reference_number' => 'nullable|string|max:100',
            'notes' => 'nullable|string',
        ]);

        $user = $request->user();
        $branchId = $this->getBranchId($request);

        try {
            $payment = $this->supplierLedgerService->recordSupplierPayment([
                'branch_id' => $branchId,
                'supplier_id' => $request->supplier_id,
                'payment_date' => $request->payment_date,
                'amount' => $request->amount,
                'payment_method' => $request->payment_method,
                'reference_number' => $request->reference_number,
                'notes' => $request->notes,
                'paid_by' => $user->id,
            ]);

            return $this->createdResponse(
                new SupplierPaymentResource($payment),
                'Supplier payment recorded successfully'
            );

        } catch (\Exception $e) {
            return $this->errorResponse(
                'Failed to record supplier payment: ' . $e->getMessage(),
                400
            );
        }
    }

    /**
     * Display the specified supplier payment
     */
    public function show(SupplierPayment $supplierPayment): JsonResponse
    {
        $this->authorize('view', $supplierPayment);

        return $this->successResponse(
            new SupplierPaymentResource($supplierPayment->load(['supplier', 'paidBy']))
        );
    }

    /**
     * Update the specified supplier payment
     */
    public function update(Request $request, SupplierPayment $supplierPayment): JsonResponse
    {
        $this->authorize('update', $supplierPayment);

        $request->validate([
            'payment_date' => 'sometimes|date',
            'reference_number' => 'nullable|string|max:100',
            'notes' => 'nullable|string',
        ]);

        $supplierPayment->update($request->only(['payment_date', 'reference_number', 'notes']));

        return $this->successResponse(
            new SupplierPaymentResource($supplierPayment->load(['supplier', 'paidBy'])),
            'Supplier payment updated successfully'
        );
    }

    /**
     * Remove the specified supplier payment
     */
    public function destroy(SupplierPayment $supplierPayment): JsonResponse
    {
        $this->authorize('delete', $supplierPayment);

        try {
            $this->supplierLedgerService->reverseSupplierPayment($supplierPayment);

            return $this->successResponse(null, 'Supplier payment deleted successfully');

        } catch (\Exception $e) {
            return $this->errorResponse(
                'Failed to delete supplier payment: ' . $e->getMessage(),
                400
            );
        }
    }

    /**
     * Get supplier payment statistics
     */
    public function statistics(Request $request): JsonResponse
    {
        $user = $request->user();
        $fromDate = $request->from_date ? \Carbon\Carbon::parse($request->from_date) : null;
        $toDate = $request->to_date ? \Carbon\Carbon::parse($request->to_date) : null;

        $stats = $this->supplierLedgerService->getPaymentStats($user->branch_id, $fromDate, $toDate);

        return $this->successResponse($stats);
    }
}
