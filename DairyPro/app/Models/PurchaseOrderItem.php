<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\SoftDeletes;

class PurchaseOrderItem extends Model
{
    use HasUuids, SoftDeletes;

    protected $fillable = [
        'purchase_order_id',
        'product_variant_id',
        'raw_material_type',
        'item_description',
        'quantity_ordered',
        'quantity_received',
        'unit',
        'unit_cost',
        'total_cost',
        'notes',
    ];

    protected $casts = [
        'quantity_ordered' => 'decimal:3',
        'quantity_received' => 'decimal:3',
        'unit_cost' => 'decimal:2',
        'total_cost' => 'decimal:2',
        'created_at' => 'datetime',
        'updated_at' => 'datetime',
        'deleted_at' => 'datetime',
    ];

    /**
     * Get the purchase order this item belongs to
     */
    public function purchaseOrder(): BelongsTo
    {
        return $this->belongsTo(PurchaseOrder::class);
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
     * Check if item is fully received
     */
    public function isFullyReceived(): bool
    {
        return $this->quantity_received >= $this->quantity_ordered;
    }

    /**
     * Check if item is partially received
     */
    public function isPartiallyReceived(): bool
    {
        return $this->quantity_received > 0 && $this->quantity_received < $this->quantity_ordered;
    }

    /**
     * Check if item is not received
     */
    public function isNotReceived(): bool
    {
        return $this->quantity_received == 0;
    }

    /**
     * Get remaining quantity to be received
     */
    public function getRemainingQuantity(): float
    {
        return $this->quantity_ordered - $this->quantity_received;
    }

    /**
     * Get completion percentage
     */
    public function getCompletionPercentage(): float
    {
        if ($this->quantity_ordered == 0) {
            return 0;
        }

        return ($this->quantity_received / $this->quantity_ordered) * 100;
    }

    /**
     * Get received cost
     */
    public function getReceivedCost(): float
    {
        return $this->unit_cost * $this->quantity_received;
    }

    /**
     * Get remaining cost
     */
    public function getRemainingCost(): float
    {
        return $this->unit_cost * $this->getRemainingQuantity();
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
}
