<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Traits\ApiResponse;
use App\Models\RawMaterialProcessing;
use App\Services\Purchase\RawMaterialProcessingService;
use App\Traits\ValidateBranchContext;
use Illuminate\Http\Request;
use Illuminate\Http\JsonResponse;

class RawMaterialProcessingController extends Controller
{
    use ApiResponse, ValidateBranchContext;

    public function __construct(
        private RawMaterialProcessingService $rawMaterialProcessingService
    ) {}

    /**
     * Display a listing of raw material processings
     */
    public function index(Request $request): JsonResponse
    {
        $request->validate([
            'raw_material_type' => 'sometimes|string',
            'from_date' => 'sometimes|date',
            'to_date' => 'sometimes|date|after_or_equal:from_date',
            'per_page' => 'sometimes|integer|min:1|max:100',
        ]);

        $user = $request->user();
        $branchId = $this->getBranchId($request);
        $query = RawMaterialProcessing::query()
            ->where('branch_id', $branchId)
            ->with(['outputs.productVariant', 'processedBy']);

        // Apply filters
        if ($request->has('raw_material_type')) {
            $query->where('raw_material_type', $request->raw_material_type);
        }

        if ($request->has('from_date')) {
            $query->where('processing_date', '>=', $request->from_date);
        }

        if ($request->has('to_date')) {
            $query->where('processing_date', '<=', $request->to_date);
        }

        $processings = $query->orderBy('processing_date', 'desc')
                            ->orderBy('created_at', 'desc')
                            ->paginate($request->get('per_page', 20));

        return $this->successResponse($processings);
    }

    /**
     * Store a newly created raw material processing
     */
    public function store(Request $request): JsonResponse
    {
        // Validate branch context is set
        $this->validateBranchContextRequired($request);
        
        $request->validate([
            'goods_receipt_id' => 'required|uuid|exists:goods_receipts,id',
            'raw_material_type' => 'required|string|max:100',
            'raw_quantity' => 'required|numeric|min:0.001',
            'raw_unit' => 'required|string|max:50',
            'processing_date' => 'required|date',
            'wastage_quantity' => 'nullable|numeric|min:0',
            'wastage_percentage' => 'nullable|numeric|min:0|max:100',
            'wastage_reason' => 'nullable|string',
            'processing_notes' => 'nullable|string',
            'outputs' => 'required|array|min:1',
            'outputs.*.product_variant_id' => 'required|uuid|exists:product_variants,id',
            'outputs.*.output_quantity' => 'required|numeric|min:0.001',
            'outputs.*.unit' => 'required|string|max:50',
            'outputs.*.conversion_rate' => 'required|numeric|min:0.0001',
            'outputs.*.notes' => 'nullable|string',
        ]);

        $user = $request->user();
        $branchId = $this->getBranchId($request);

        // Validate processing data
        $validationErrors = $this->rawMaterialProcessingService->validateProcessingData($request->all());
        if (!empty($validationErrors)) {
            return $this->errorResponse('Validation failed', 400, ['errors' => $validationErrors]);
        }

        try {
            $processing = $this->rawMaterialProcessingService->processRawMaterials([
                'branch_id' => $branchId,
                'goods_receipt_id' => $request->goods_receipt_id,
                'raw_material_type' => $request->raw_material_type,
                'raw_quantity' => $request->raw_quantity,
                'raw_unit' => $request->raw_unit,
                'processing_date' => $request->processing_date,
                'wastage_quantity' => $request->wastage_quantity ?? 0,
                'wastage_percentage' => $request->wastage_percentage ?? 0,
                'wastage_reason' => $request->wastage_reason,
                'processing_notes' => $request->processing_notes,
                'outputs' => $request->outputs,
                'processed_by' => $user->id,
            ]);

            return $this->createdResponse(
                $processing,
                'Raw material processing created successfully'
            );

        } catch (\Exception $e) {
            return $this->errorResponse(
                'Failed to create raw material processing: ' . $e->getMessage(),
                400
            );
        }
    }

    /**
     * Display the specified raw material processing
     */
    public function show(RawMaterialProcessing $rawMaterialProcessing): JsonResponse
    {
        $this->authorize('view', $rawMaterialProcessing);

        return $this->successResponse(
            $rawMaterialProcessing->load(['outputs.productVariant', 'processedBy'])
        );
    }

    /**
     * Update the specified raw material processing
     */
    public function update(Request $request, RawMaterialProcessing $rawMaterialProcessing): JsonResponse
    {
        $this->authorize('update', $rawMaterialProcessing);

        $request->validate([
            'processing_date' => 'sometimes|date',
            'notes' => 'nullable|string',
        ]);

        $rawMaterialProcessing->update($request->only(['processing_date', 'notes']));

        return $this->successResponse(
            $rawMaterialProcessing->load(['outputs.productVariant', 'processedBy']),
            'Raw material processing updated successfully'
        );
    }

    /**
     * Remove the specified raw material processing
     */
    public function destroy(RawMaterialProcessing $rawMaterialProcessing): JsonResponse
    {
        $this->authorize('delete', $rawMaterialProcessing);

        $rawMaterialProcessing->delete();

        return $this->successResponse(null, 'Raw material processing deleted successfully');
    }

    /**
     * Get raw material processing statistics
     */
    public function statistics(Request $request): JsonResponse
    {
        $user = $request->user();
        $fromDate = $request->from_date ? \Carbon\Carbon::parse($request->from_date) : null;
        $toDate = $request->to_date ? \Carbon\Carbon::parse($request->to_date) : null;

        $branchId = $this->getBranchId($request);
        $stats = $this->rawMaterialProcessingService->getProcessingStats($branchId, $fromDate, $toDate);

        return $this->successResponse($stats);
    }

    /**
     * Get conversion efficiency analysis
     */
    public function conversionEfficiency(Request $request): JsonResponse
    {
        $user = $request->user();
        $fromDate = $request->from_date ? \Carbon\Carbon::parse($request->from_date) : null;
        $toDate = $request->to_date ? \Carbon\Carbon::parse($request->to_date) : null;

        $branchId = $this->getBranchId($request);
        $efficiency = $this->rawMaterialProcessingService->getConversionEfficiencyReport($branchId, $fromDate, $toDate);

        return $this->successResponse($efficiency);
    }

    /**
     * Get optimal conversion rates
     */
    public function optimalRates(Request $request): JsonResponse
    {
        $branchId = $this->getBranchId($request);
        $rawMaterialType = $request->raw_material_type;

        $rates = $this->rawMaterialProcessingService->getOptimalConversionRates($branchId, $rawMaterialType);

        return $this->successResponse($rates);
    }
}
