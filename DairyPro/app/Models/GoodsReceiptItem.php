<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class GoodsReceiptItem extends Model
{
    use HasUuids;

    protected $fillable = [
        'goods_receipt_id',
        'product_variant_id',
        'raw_material_type',
        'item_description',
        'quantity_received',
        'unit',
        'unit_cost',
        'total_cost',
        'quality_notes',
        'notes',
    ];

    protected $casts = [
        'quantity_received' => 'decimal:3',
        'unit_cost' => 'decimal:2',
        'total_cost' => 'decimal:2',
        'created_at' => 'datetime',
        'updated_at' => 'datetime',
    ];

    /**
     * Get the goods receipt this item belongs to
     */
    public function goodsReceipt(): BelongsTo
    {
        return $this->belongsTo(GoodsReceipt::class);
    }

    /**
     * Get the product variant for this item (for branded products)
     */
    public function productVariant(): BelongsTo
    {
        return $this->belongsTo(ProductVariant::class);
    }

    /**
     * Check if this is a branded product item
     */
    public function isBrandedProduct(): bool
    {
        return ! is_null($this->product_variant_id);
    }

    /**
     * Check if this is a raw material item
     */
    public function isRawMaterial(): bool
    {
        return ! is_null($this->raw_material_type);
    }

    /**
     * Get item type description
     */
    public function getItemTypeDescription(): string
    {
        if ($this->isBrandedProduct()) {
            return 'Branded Product';
        } elseif ($this->isRawMaterial()) {
            return 'Raw Material: '.ucfirst(str_replace('_', ' ', $this->raw_material_type));
        }

        return 'Other';
    }

    /**
     * Get item name
     */
    public function getItemName(): string
    {
        if ($this->isBrandedProduct() && $this->productVariant) {
            return $this->productVariant->name;
        }

        return $this->item_description;
    }

    /**
     * Get cost per unit
     */
    public function getCostPerUnit(): float
    {
        return (float) $this->unit_cost;
    }

    /**
     * Get total cost
     */
    public function getTotalCost(): float
    {
        return (float) $this->total_cost;
    }

    /**
     * Check if item has quality notes
     */
    public function hasQualityNotes(): bool
    {
        return ! empty($this->quality_notes);
    }

    /**
     * Get raw material type in human readable format
     */
    public function getRawMaterialTypeDisplay(): string
    {
        if ($this->isRawMaterial()) {
            return ucfirst(str_replace('_', ' ', $this->raw_material_type));
        }

        return 'N/A';
    }
}
