<?php

declare(strict_types=1);

namespace App\Models;

use App\Models\Scopes\PortalOwnerContextScope;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

class PurchaseOrder extends Model
{
    use HasUuids, SoftDeletes;

    protected $fillable = [
        'business_id',
        'branch_id',
        'supplier_id',
        'order_number',
        'order_date',
        'expected_delivery_date',
        'status',
        'total_amount',
        'received_amount',
        'notes',
        'created_by',
        'approved_by',
        'approved_at',
    ];

    protected $casts = [
        'order_date' => 'date',
        'expected_delivery_date' => 'date',
        'total_amount' => 'decimal:2',
        'received_amount' => 'decimal:2',
        'approved_at' => 'datetime',
        'created_at' => 'datetime',
        'updated_at' => 'datetime',
        'deleted_at' => 'datetime',
    ];

    protected static function booted(): void
    {
        static::addGlobalScope(new PortalOwnerContextScope);
        static::creating(function (PurchaseOrder $model) {
            if (empty($model->business_id) && ! empty($model->branch_id)) {
                $branch = Branch::find($model->branch_id);
                if ($branch && isset($branch->business_id)) {
                    $model->business_id = $branch->business_id;
                }
            }
        });
    }

    /**
     * Get the branch this purchase order belongs to
     */
    public function branch(): BelongsTo
    {
        return $this->belongsTo(Branch::class);
    }

    /**
     * Get the supplier for this purchase order
     */
    public function supplier(): BelongsTo
    {
        return $this->belongsTo(Supplier::class);
    }

    /**
     * Get the user who created this purchase order
     */
    public function createdBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    /**
     * Get the user who approved this purchase order
     */
    public function approvedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'approved_by');
    }

    /**
     * Get all items for this purchase order
     */
    public function items(): HasMany
    {
        return $this->hasMany(PurchaseOrderItem::class);
    }

    /**
     * Get all goods receipts for this purchase order
     */
    public function goodsReceipts(): HasMany
    {
        return $this->hasMany(GoodsReceipt::class);
    }

    /**
     * Check if purchase order is draft
     */
    public function isDraft(): bool
    {
        return $this->status === 'draft';
    }

    /**
     * Check if purchase order is sent
     */
    public function isSent(): bool
    {
        return $this->status === 'sent';
    }

    /**
     * Check if purchase order is confirmed
     */
    public function isConfirmed(): bool
    {
        return $this->status === 'confirmed';
    }

    /**
     * Check if purchase order is partially received
     */
    public function isPartiallyReceived(): bool
    {
        return $this->status === 'partial';
    }

    /**
     * Check if purchase order is fully received
     */
    public function isFullyReceived(): bool
    {
        return $this->status === 'received';
    }

    /**
     * Check if purchase order is cancelled
     */
    public function isCancelled(): bool
    {
        return $this->status === 'cancelled';
    }

    /**
     * Check if purchase order can be modified
     */
    public function canBeModified(): bool
    {
        return in_array($this->status, ['draft', 'sent']);
    }

    /**
     * Check if purchase order can be cancelled
     */
    public function canBeCancelled(): bool
    {
        return ! in_array($this->status, ['received', 'cancelled']);
    }

    /**
     * Get remaining amount to be received
     */
    public function getRemainingAmount(): float
    {
        return $this->total_amount - $this->received_amount;
    }

    /**
     * Get completion percentage
     */
    public function getCompletionPercentage(): float
    {
        if ($this->total_amount == 0) {
            return 0;
        }

        return ($this->received_amount / $this->total_amount) * 100;
    }

    /**
     * Check if all items are fully received
     */
    public function areAllItemsReceived(): bool
    {
        return $this->items()->whereRaw('quantity_ordered > quantity_received')->count() === 0;
    }

    /**
     * Check if any items are partially received
     */
    public function hasPartiallyReceivedItems(): bool
    {
        return $this->items()->whereRaw('quantity_received > 0 AND quantity_ordered > quantity_received')->count() > 0;
    }

    /**
     * Get total quantity ordered
     */
    public function getTotalQuantityOrdered(): float
    {
        return (float) $this->items()->sum('quantity_ordered');
    }

    /**
     * Get total quantity received
     */
    public function getTotalQuantityReceived(): float
    {
        return (float) $this->items()->sum('quantity_received');
    }

    /**
     * Get items that are not fully received
     */
    public function getPendingItems()
    {
        return $this->items()->whereRaw('quantity_ordered > quantity_received');
    }

    /**
     * Get items that are fully received
     */
    public function getReceivedItems()
    {
        return $this->items()->whereRaw('quantity_ordered <= quantity_received');
    }
}
