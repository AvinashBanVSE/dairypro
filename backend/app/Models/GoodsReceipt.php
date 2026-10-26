<?php

declare(strict_types=1);

namespace App\Models;

use App\Models\Scopes\PortalOwnerContextScope;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

class GoodsReceipt extends Model
{
    use HasUuids, SoftDeletes;

    protected $fillable = [
        'business_id',
        'branch_id',
        'purchase_order_id',
        'supplier_id',
        'receipt_number',
        'receipt_date',
        'status',
        'processed_at',
        'total_amount',
        'notes',
        'received_by',
    ];

    protected $casts = [
        'receipt_date' => 'date',
        'processed_at' => 'datetime',
        'total_amount' => 'decimal:2',
        'created_at' => 'datetime',
        'updated_at' => 'datetime',
        'deleted_at' => 'datetime',
    ];

    protected static function booted(): void
    {
        static::addGlobalScope(new PortalOwnerContextScope);
        static::creating(function (GoodsReceipt $model) {
            if (empty($model->business_id) && ! empty($model->branch_id)) {
                $branch = Branch::find($model->branch_id);
                if ($branch && isset($branch->business_id)) {
                    $model->business_id = $branch->business_id;
                }
            }
        });
    }

    /**
     * Get the branch this goods receipt belongs to
     */
    public function branch(): BelongsTo
    {
        return $this->belongsTo(Branch::class);
    }

    /**
     * Get the purchase order this receipt belongs to (optional)
     */
    public function purchaseOrder(): BelongsTo
    {
        return $this->belongsTo(PurchaseOrder::class);
    }

    /**
     * Get the supplier for this goods receipt
     */
    public function supplier(): BelongsTo
    {
        return $this->belongsTo(Supplier::class);
    }

    /**
     * Get the user who received the goods
     */
    public function receivedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'received_by');
    }

    /**
     * Get all items for this goods receipt
     */
    public function items(): HasMany
    {
        return $this->hasMany(GoodsReceiptItem::class);
    }

    /**
     * Get all raw material processings for this receipt
     */
    public function rawMaterialProcessings(): HasMany
    {
        return $this->hasMany(RawMaterialProcessing::class);
    }

    /**
     * Check if goods receipt is pending
     */
    public function isPending(): bool
    {
        return $this->status === 'pending';
    }

    /**
     * Check if goods receipt is processed
     */
    public function isProcessed(): bool
    {
        return $this->status === 'processed';
    }

    /**
     * Check if goods receipt is cancelled
     */
    public function isCancelled(): bool
    {
        return $this->status === 'cancelled';
    }

    /**
     * Check if goods receipt is reversed
     */
    public function isReversed(): bool
    {
        return $this->status === 'reversed';
    }

    /**
     * Check if goods receipt can be modified
     */
    public function canBeModified(): bool
    {
        return $this->status === 'pending';
    }

    /**
     * Check if goods receipt can be cancelled
     */
    public function canBeCancelled(): bool
    {
        return ! in_array($this->status, ['cancelled', 'reversed']);
    }

    /**
     * Check if goods receipt can be reversed (only processed GRs)
     */
    public function canBeReversed(): bool
    {
        return $this->status === 'processed';
    }

    /**
     * Get total quantity received
     */
    public function getTotalQuantityReceived(): float
    {
        return (float) $this->items()->sum('quantity_received');
    }

    /**
     * Get items that are raw materials
     */
    public function getRawMaterialItems()
    {
        return $this->items()->whereNotNull('raw_material_type');
    }

    /**
     * Get items that are branded products
     */
    public function getBrandedProductItems()
    {
        return $this->items()->whereNotNull('product_variant_id');
    }

    /**
     * Check if receipt has raw materials
     */
    public function hasRawMaterials(): bool
    {
        return $this->getRawMaterialItems()->count() > 0;
    }

    /**
     * Check if receipt has branded products
     */
    public function hasBrandedProducts(): bool
    {
        return $this->getBrandedProductItems()->count() > 0;
    }

    /**
     * Check if receipt is from a purchase order
     */
    public function isFromPurchaseOrder(): bool
    {
        return ! is_null($this->purchase_order_id);
    }

    /**
     * Get receipt type description
     */
    public function getReceiptTypeDescription(): string
    {
        if ($this->hasRawMaterials() && $this->hasBrandedProducts()) {
            return 'Mixed (Raw Materials + Branded Products)';
        } elseif ($this->hasRawMaterials()) {
            return 'Raw Materials Only';
        } elseif ($this->hasBrandedProducts()) {
            return 'Branded Products Only';
        }

        return 'Other';
    }
}
