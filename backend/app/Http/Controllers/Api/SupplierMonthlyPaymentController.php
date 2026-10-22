<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Resources\SupplierMonthlyPaymentResource;
use App\Http\Traits\ApiResponse;
use App\Models\SupplierMonthlyPayment;
use App\Services\Accounting\SupplierMonthlyBillingService;
use App\Traits\ValidateBranchContext;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class SupplierMonthlyPaymentController extends Controller
{
    use ApiResponse, ValidateBranchContext;

    public function __construct(
        private SupplierMonthlyBillingService $billingService
    ) {}

    /**
     * Display a listing of monthly payments
     */
    public function index(Request $request): JsonResponse
    {
        $this->authorize('viewAny', SupplierMonthlyPayment::class);

        $request->validate([
            'supplier_id' => 'sometimes|uuid|exists:suppliers,id',
            'statement_id' => 'sometimes|uuid|exists:supplier_monthly_statements,id',
            'payment_method' => 'sometimes|in:cash,upi,card,cheque,bank_transfer',
            'from_date' => 'sometimes|date',
            'to_date' => 'sometimes|date|after_or_equal:from_date',
            'per_page' => 'sometimes|integer|min:1|max:100',
        ]);

        $user = $request->user();
        $branchId = $this->getBranchId($request);
        $query = SupplierMonthlyPayment::query()
            ->where('branch_id', $branchId)
            ->with(['supplier', 'statement', 'recordedBy']);

        // Apply filters
        if ($request->has('supplier_id')) {
            $query->where('supplier_id', $request->supplier_id);
        }

        if ($request->has('statement_id')) {
            $query->where('statement_id', $request->statement_id);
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
            SupplierMonthlyPaymentResource::collection($payments)->response()->getData(true)
        );
    }

    /**
     * Record a monthly payment
     */
    public function store(Request $request): JsonResponse
    {
        $this->authorize('create', SupplierMonthlyPayment::class);

        // Validate branch context is set
        $this->validateBranchContextRequired($request);

        $request->validate([
            'statement_id' => 'required|uuid|exists:supplier_monthly_statements,id',
            'amount' => 'required|numeric|min:0.01',
            'payment_method' => 'required|in:cash,upi,card,cheque,bank_transfer',
            'payment_date' => 'required|date',
            'reference_number' => 'nullable|string|max:100',
            'notes' => 'nullable|string',
        ]);

        $user = $request->user();

        try {
            $payment = $this->billingService->recordMonthlyPayment(
                $request->statement_id,
                (float) $request->amount,
                $request->payment_method,
                $request->payment_date,
                $user->id,
                $request->reference_number,
                $request->notes
            );

            return $this->createdResponse(
                new SupplierMonthlyPaymentResource($payment->load(['supplier', 'statement', 'recordedBy'])),
                'Monthly payment recorded successfully'
            );

        } catch (\Exception $e) {
            return $this->errorResponse(
                'Failed to record monthly payment: '.$e->getMessage(),
                400
            );
        }
    }

    /**
     * Display the specified payment
     */
    public function show(SupplierMonthlyPayment $payment): JsonResponse
    {
        $this->authorize('view', $payment);

        return $this->successResponse(
            new SupplierMonthlyPaymentResource($payment->load(['supplier', 'statement', 'recordedBy']))
        );
    }

    /**
     * Get payments for a specific statement
     */
    public function statementPayments(Request $request, string $statementId): JsonResponse
    {
        $user = $request->user();
        $branchId = $this->getBranchId($request);

        // Verify statement belongs to user's branch
        $statement = \App\Models\SupplierMonthlyStatement::where('id', $statementId)
            ->where('branch_id', $branchId)
            ->first();

        if (! $statement) {
            return $this->notFoundResponse('Statement not found');
        }

        $payments = SupplierMonthlyPayment::where('statement_id', $statementId)
            ->with(['recordedBy'])
            ->orderBy('payment_date', 'desc')
            ->orderBy('created_at', 'desc')
            ->get();

        return $this->successResponse(
            SupplierMonthlyPaymentResource::collection($payments)
        );
    }

    /**
     * Get payments for a specific supplier
     */
    public function supplierPayments(Request $request, string $supplierId): JsonResponse
    {
        $request->validate([
            'from_date' => 'sometimes|date',
            'to_date' => 'sometimes|date|after_or_equal:from_date',
            'per_page' => 'sometimes|integer|min:1|max:100',
        ]);

        $user = $request->user();
        $branchId = $this->getBranchId($request);

        // Verify supplier belongs to user's branch
        $supplier = \App\Models\Supplier::where('id', $supplierId)
            ->where('branch_id', $branchId)
            ->first();

        if (! $supplier) {
            return $this->notFoundResponse('Supplier not found');
        }

        $query = SupplierMonthlyPayment::where('supplier_id', $supplierId)
            ->with(['statement', 'recordedBy']);

        // Apply date filters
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
            SupplierMonthlyPaymentResource::collection($payments)->response()->getData(true)
        );
    }
}
