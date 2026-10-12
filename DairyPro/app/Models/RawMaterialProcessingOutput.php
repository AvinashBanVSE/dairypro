<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class RawMaterialProcessingOutput extends Model
{
    use HasUuids;

    protected $fillable = [
        'raw_material_processing_id',
        'product_variant_id',
        'output_quantity',
        'unit',
        'conversion_rate',
        'notes',
    ];

    protected $casts = [
        'output_quantity' => 'decimal:3',
        'conversion_rate' => 'decimal:4',
        'created_at' => 'datetime',
        'updated_at' => 'datetime',
    ];

    /**
     * Get the raw material processing this output belongs to
     */
    public function rawMaterialProcessing(): BelongsTo
    {
        return $this->belongsTo(RawMaterialProcessing::class);
    }

    /**
     * Get the product variant for this output
     */
    public function productVariant(): BelongsTo
    {
        return $this->belongsTo(ProductVariant::class);
    }

    /**
     * Get the product name
     */
    public function getProductName(): string
    {
        return $this->productVariant->name ?? 'Unknown Product';
    }

    /**
     * Get the product SKU
     */
    public function getProductSku(): string
    {
        return $this->productVariant->sku ?? 'Unknown SKU';
    }

    /**
     * Get conversion rate in human readable format
     */
    public function getConversionRateDisplay(): string
    {
        return $this->conversion_rate.' '.$this->rawMaterialProcessing->raw_unit.' per '.$this->unit;
    }

    /**
     * Get output summary
     */
    public function getOutputSummary(): array
    {
        return [
            'product_name' => $this->getProductName(),
            'product_sku' => $this->getProductSku(),
            'output_quantity' => $this->output_quantity,
            'unit' => $this->unit,
            'conversion_rate' => $this->conversion_rate,
            'conversion_rate_display' => $this->getConversionRateDisplay(),
        ];
    }
}
