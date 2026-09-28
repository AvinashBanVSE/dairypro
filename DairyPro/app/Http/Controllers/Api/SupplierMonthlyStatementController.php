<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Traits\ApiResponse;
use App\Http\Resources\SupplierMonthlyStatementResource;
use App\Models\SupplierMonthlyStatement;
use App\Services\Accounting\SupplierMonthlyBillingService;
use App\Traits\ValidateBranchContext;
use Illuminate\Http\Request;
use Illuminate\Http\JsonResponse;
use Carbon\Carbon;

class SupplierMonthlyStatementController extends Controller
{
    use ApiResponse, ValidateBranchContext;

    public function __construct(
        private SupplierMonthlyBillingService $billingService
    ) {}

    /**
     * Display a listing of monthly statements
     */
    public function index(Request $request): JsonResponse
    {
        $this->authorize('viewAny', SupplierMonthlyStatement::class);

        $request->validate([
            'supplier_id' => 'sometimes|uuid|exists:suppliers,id',
            'month' => 'sometimes|date_format:Y-m',
            'status' => 'sometimes|in:draft,generated,sent,acknowledged,paid',
            'per_page' => 'sometimes|integer|min:1|max:100',
        ]);

        $user = $request->user();
        $branchId = $this->getBranchId($request);
        $query = SupplierMonthlyStatement::query()
            ->where('branch_id', $branchId)
            ->with(['supplier', 'payments']);

        // Apply filters
        if ($request->has('supplier_id')) {
            $query->where('supplier_id', $request->supplier_id);
        }

        if ($request->has('month')) {
            $query->where('statement_month', $request->month);
        }

        if ($request->has('status')) {
            $query->where('status', $request->status);
        }

        $statements = $query->orderBy('statement_month', 'desc')
                          ->orderBy('created_at', 'desc')
                          ->paginate($request->get('per_page', 20));

        return $this->successResponse(
            SupplierMonthlyStatementResource::collection($statements)->response()->getData(true)
        );
    }

    /**
     * Generate monthly statement for a supplier
     */
    public function generate(Request $request): JsonResponse
    {
        $request->validate([
            'supplier_id' => 'required|uuid|exists:suppliers,id',
            'month' => 'required|date_format:Y-m',
        ]);

        $user = $request->user();

        try {
            $statement = $this->billingService->generateMonthlyStatement(
                $request->supplier_id,
                $request->month,
                $user->id
            );

            return $this->createdResponse(
                new SupplierMonthlyStatementResource($statement->load(['supplier', 'payments'])),
                'Monthly statement generated successfully'
            );

        } catch (\Exception $e) {
            return $this->errorResponse(
                'Failed to generate monthly statement: ' . $e->getMessage(),
                400
            );
        }
    }

    /**
     * Generate monthly statements for all suppliers in branch
     */
    public function generateAll(Request $request): JsonResponse
    {
        $request->validate([
            'month' => 'required|date_format:Y-m',
        ]);

        $user = $request->user();

        try {
            $results = $this->billingService->generateMonthlyStatementsForBranch(
                $user->branch_id,
                $request->month,
                $user->id
            );

            return $this->createdResponse(
                $results,
                "Generated {$results['total_generated']} statements with {$results['total_errors']} errors"
            );

        } catch (\Exception $e) {
            return $this->errorResponse(
                'Failed to generate monthly statements: ' . $e->getMessage(),
                400
            );
        }
    }

    /**
     * Display the specified statement
     */
    public function show(SupplierMonthlyStatement $statement): JsonResponse
    {
        $this->authorize('view', $statement);

        $statement->load(['supplier', 'payments.recordedBy']);

        return $this->successResponse(
            new SupplierMonthlyStatementResource($statement)
        );
    }

    /**
     * Get detailed statement with transactions
     */
    public function details(SupplierMonthlyStatement $statement): JsonResponse
    {
        $this->authorize('view', $statement);

        try {
            $details = $this->billingService->getMonthlyStatement($statement->id);

            return $this->successResponse($details);

        } catch (\Exception $e) {
            return $this->errorResponse(
                'Failed to get statement details: ' . $e->getMessage(),
                400
            );
        }
    }

    /**
     * Update statement status
     */
    public function updateStatus(Request $request, SupplierMonthlyStatement $statement): JsonResponse
    {
        $this->authorize('update', $statement);

        $request->validate([
            'status' => 'required|in:generated,sent,acknowledged,paid',
        ]);

        $updateData = ['status' => $request->status];

        // Set appropriate timestamp based on status
        switch ($request->status) {
            case 'sent':
                $updateData['sent_at'] = now();
                break;
            case 'acknowledged':
                $updateData['acknowledged_at'] = now();
                break;
            case 'paid':
                $updateData['paid_at'] = now();
                break;
        }

        $statement->update($updateData);

        return $this->successResponse(
            new SupplierMonthlyStatementResource($statement->load(['supplier', 'payments'])),
            'Statement status updated successfully'
        );
    }

    /**
     * Get supplier monthly statements
     */
    public function supplierStatements(Request $request, string $supplierId): JsonResponse
    {
        $request->validate([
            'limit' => 'sometimes|integer|min:1|max:24',
        ]);

        $user = $request->user();
        $branchId = $this->getBranchId($request);

        // Verify supplier belongs to user's branch
        $supplier = \App\Models\Supplier::where('id', $supplierId)
            ->where('branch_id', $branchId)
            ->first();

        if (!$supplier) {
            return $this->notFoundResponse('Supplier not found');
        }

        try {
            $statements = $this->billingService->getSupplierMonthlyStatements(
                $supplierId,
                $request->get('limit', 12)
            );

            return $this->successResponse($statements);

        } catch (\Exception $e) {
            return $this->errorResponse(
                'Failed to get supplier statements: ' . $e->getMessage(),
                400
            );
        }
    }

    /**
     * Get branch monthly statements
     */
    public function branchStatements(Request $request): JsonResponse
    {
        $request->validate([
            'month' => 'sometimes|date_format:Y-m',
        ]);

        $user = $request->user();

        try {
            $statements = $this->billingService->getBranchMonthlyStatements(
                $user->branch_id,
                $request->month
            );

            return $this->successResponse($statements);

        } catch (\Exception $e) {
            return $this->errorResponse(
                'Failed to get branch statements: ' . $e->getMessage(),
                400
            );
        }
    }
}
