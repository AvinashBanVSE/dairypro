<?php

declare(strict_types=1);

namespace App\Services\Purchase;

use App\Models\GoodsReceipt;
use App\Models\RawMaterialProcessing;
use App\Models\RawMaterialProcessingOutput;
use App\Services\Inventory\StockMovementService;
use Illuminate\Support\Facades\DB;

class RawMaterialProcessingService
{
    public function __construct(
        private StockMovementService $stockService
    ) {}

    /**
     * Process raw materials into finished products
     */
    public function processRawMaterials(array $data): RawMaterialProcessing
    {
        return DB::transaction(function () use ($data) {
            // Create raw material processing record
            $processing = RawMaterialProcessing::create([
                'branch_id' => $data['branch_id'],
                'goods_receipt_id' => $data['goods_receipt_id'],
                'raw_material_type' => $data['raw_material_type'],
                'raw_quantity' => $data['raw_quantity'],
                'raw_unit' => $data['raw_unit'],
                'processing_date' => $data['processing_date'],
                'wastage_quantity' => $data['wastage_quantity'] ?? 0,
                'wastage_percentage' => $data['wastage_percentage'] ?? 0,
                'wastage_reason' => $data['wastage_reason'] ?? null,
                'processing_notes' => $data['processing_notes'] ?? null,
                'processed_by' => $data['processed_by'],
            ]);

            // Create output products
            foreach ($data['outputs'] as $outputData) {
                $output = RawMaterialProcessingOutput::create([
                    'raw_material_processing_id' => $processing->id,
                    'product_variant_id' => $outputData['product_variant_id'],
                    'output_quantity' => $outputData['output_quantity'],
                    'unit' => $outputData['unit'],
                    'conversion_rate' => $outputData['conversion_rate'],
                    'notes' => $outputData['notes'] ?? null,
                ]);

                // Add finished product to inventory
                // Convert output_quantity (content) to package count using variant's content_quantity
                $packageCount = (int) ceil($outputData['output_quantity'] / $outputData['conversion_rate']);

                $this->stockService->addStock(
                    $data['branch_id'],
                    $outputData['product_variant_id'],
                    $packageCount,
                    'processing',
                    'Raw material processing: '.$processing->raw_material_type,
                    'raw_material_processing',
                    $processing->id,
                    $data['processed_by']
                );
            }

            return $processing->load(['outputs.productVariant', 'goodsReceipt', 'processedBy']);
        });
    }

    /**
     * Get processing statistics
     */
    public function getProcessingStats(string $branchId, $fromDate = null, $toDate = null): array
    {
        $query = RawMaterialProcessing::where('branch_id', $branchId);

        if ($fromDate) {
            $query->where('processing_date', '>=', $fromDate);
        }

        if ($toDate) {
            $query->where('processing_date', '<=', $toDate);
        }

        $stats = $query->selectRaw('
            raw_material_type,
            COUNT(*) as processing_count,
            SUM(raw_quantity) as total_raw_quantity,
            SUM(wastage_quantity) as total_wastage,
            AVG(wastage_percentage) as avg_wastage_percentage
        ')
            ->groupBy('raw_material_type')
            ->get();

        $summary = [
            'total_processings' => 0,
            'total_raw_quantity' => 0,
            'total_wastage' => 0,
            'avg_wastage_percentage' => 0,
            'by_material_type' => [],
        ];

        foreach ($stats as $stat) {
            $summary['total_processings'] += $stat->processing_count;
            $summary['total_raw_quantity'] += $stat->total_raw_quantity;
            $summary['total_wastage'] += $stat->total_wastage;
            $summary['by_material_type'][$stat->raw_material_type] = [
                'processing_count' => $stat->processing_count,
                'total_raw_quantity' => $stat->total_raw_quantity,
                'total_wastage' => $stat->total_wastage,
                'avg_wastage_percentage' => $stat->avg_wastage_percentage,
            ];
        }

        if ($summary['total_processings'] > 0) {
            $summary['avg_wastage_percentage'] = $summary['total_wastage'] / $summary['total_raw_quantity'] * 100;
        }

        return $summary;
    }

    /**
     * Get conversion efficiency report
     */
    public function getConversionEfficiencyReport(string $branchId, $fromDate = null, $toDate = null): array
    {
        $query = RawMaterialProcessing::where('branch_id', $branchId);

        if ($fromDate) {
            $query->where('processing_date', '>=', $fromDate);
        }

        if ($toDate) {
            $query->where('processing_date', '<=', $toDate);
        }

        $processings = $query->with(['outputs.productVariant'])
            ->orderBy('processing_date', 'desc')
            ->get();

        $report = [];
        foreach ($processings as $processing) {
            $report[] = [
                'processing_id' => $processing->id,
                'processing_date' => $processing->processing_date,
                'raw_material_type' => $processing->raw_material_type,
                'raw_quantity' => $processing->raw_quantity,
                'wastage_quantity' => $processing->wastage_quantity,
                'wastage_percentage' => $processing->getWastagePercentage(),
                'effective_quantity' => $processing->getEffectiveRawQuantity(),
                'conversion_efficiency' => $processing->getConversionEfficiency(),
                'output_products' => $processing->getOutputProductsSummary(),
            ];
        }

        return $report;
    }

    /**
     * Validate raw material processing data
     */
    public function validateProcessingData(array $data): array
    {
        $errors = [];

        // Validate goods receipt
        if (! isset($data['goods_receipt_id'])) {
            $errors[] = 'Goods receipt is required';
        } else {
            $goodsReceipt = GoodsReceipt::find($data['goods_receipt_id']);
            if (! $goodsReceipt) {
                $errors[] = 'Invalid goods receipt';
            } elseif (! $goodsReceipt->hasRawMaterials()) {
                $errors[] = 'Goods receipt does not contain raw materials';
            }
        }

        // Validate raw material data
        if (! isset($data['raw_material_type']) || empty($data['raw_material_type'])) {
            $errors[] = 'Raw material type is required';
        }

        if (! isset($data['raw_quantity']) || $data['raw_quantity'] <= 0) {
            $errors[] = 'Valid raw quantity is required';
        }

        if (! isset($data['raw_unit']) || empty($data['raw_unit'])) {
            $errors[] = 'Raw unit is required';
        }

        // Validate outputs
        if (! isset($data['outputs']) || empty($data['outputs'])) {
            $errors[] = 'At least one output product is required';
        } else {
            foreach ($data['outputs'] as $index => $output) {
                if (! isset($output['product_variant_id'])) {
                    $errors[] = 'Product variant is required for output '.($index + 1);
                }

                if (! isset($output['output_quantity']) || $output['output_quantity'] <= 0) {
                    $errors[] = 'Valid output quantity is required for output '.($index + 1);
                }

                if (! isset($output['conversion_rate']) || $output['conversion_rate'] <= 0) {
                    $errors[] = 'Valid conversion rate is required for output '.($index + 1);
                }

                if (! isset($output['unit']) || empty($output['unit'])) {
                    $errors[] = 'Unit is required for output '.($index + 1);
                }
            }
        }

        // Validate wastage
        if (isset($data['wastage_quantity']) && $data['wastage_quantity'] > $data['raw_quantity']) {
            $errors[] = 'Wastage quantity cannot exceed raw quantity';
        }

        return $errors;
    }

    /**
     * Calculate optimal conversion rates based on historical data
     */
    public function getOptimalConversionRates(string $branchId, string $rawMaterialType): array
    {
        $processings = RawMaterialProcessing::where('branch_id', $branchId)
            ->where('raw_material_type', $rawMaterialType)
            ->with('outputs')
            ->get();

        if ($processings->isEmpty()) {
            return [];
        }

        $rates = [];
        foreach ($processings as $processing) {
            foreach ($processing->outputs as $output) {
                $productId = $output->product_variant_id;
                if (! isset($rates[$productId])) {
                    $rates[$productId] = [];
                }
                $rates[$productId][] = $output->conversion_rate;
            }
        }

        $optimalRates = [];
        foreach ($rates as $productId => $conversionRates) {
            $optimalRates[$productId] = [
                'min_rate' => min($conversionRates),
                'max_rate' => max($conversionRates),
                'avg_rate' => array_sum($conversionRates) / count($conversionRates),
                'recommended_rate' => array_sum($conversionRates) / count($conversionRates),
            ];
        }

        return $optimalRates;
    }
}
