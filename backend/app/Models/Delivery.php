<?php

declare(strict_types=1);

namespace App\Models;

use App\Enums\DeliveryStatus;
use App\Models\Scopes\PortalOwnerContextScope;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class Delivery extends Model
{
    use HasFactory, HasUuids;

    protected $fillable = [
        'business_id',
        'branch_id',
        'delivery_group_id',
        'subscription_id',
        'customer_id',
        'product_variant_id',
        'package_quantity',           // NEW: Integer count of packages to deliver
        'delivered_package_count',    // NEW: Actual packages delivered
        'unit_price',
        'discount_amount',
        'total_amount',
        'delivery_date',
        'delivery_slot',
        'assigned_to',
        'assigned_at',
        'status',
        'completed_at',
        'gps_latitude',
        'gps_longitude',
        'gps_captured',
        'delivery_note',
    ];

    protected $casts = [
        'package_quantity' => 'integer',           // NEW: Always integer
        'delivered_package_count' => 'integer',    // NEW: Always integer
        'unit_price' => 'decimal:2',
        'discount_amount' => 'decimal:2',
        'total_amount' => 'decimal:2',
        'gps_latitude' => 'decimal:8',
        'gps_longitude' => 'decimal:8',
        'gps_captured' => 'boolean',
        'delivery_date' => 'date',
        'assigned_at' => 'datetime',
        'completed_at' => 'datetime',
        'created_at' => 'datetime',
        'updated_at' => 'datetime',
    ];

    /**
     * Boot the model and add global scopes
     */
    protected static function booted(): void
    {
        static::addGlobalScope(new PortalOwnerContextScope);

        static::creating(function (Delivery $delivery) {
            // Auto-fill branch_id and business_id if missing
            if (empty($delivery->branch_id) || empty($delivery->business_id)) {
                if ($delivery->customer_id) {
                    $cust = Customer::query()->find($delivery->customer_id);
                    if ($cust) {
                        $delivery->branch_id = $delivery->branch_id ?? $cust->branch_id;
                        $delivery->business_id = $delivery->business_id ?? $cust->business_id;
                    }
                }
            }
            // Default package_quantity to 1 if not provided (for legacy tests using quantity)
            if (empty($delivery->package_quantity)) {
                $delivery->package_quantity = 1;
            }
        });
    }

    /**
     * Get the business this delivery belongs to
     */
    public function business(): BelongsTo
    {
        return $this->belongsTo(Business::class);
    }

    /**
     * Get the branch this delivery belongs to
     */
    public function branch(): BelongsTo
    {
        return $this->belongsTo(Branch::class);
    }

    /**
     * Get the subscription this delivery belongs to
     */
    public function subscription(): BelongsTo
    {
        return $this->belongsTo(Subscription::class);
    }

    /**
     * Get the customer for this delivery
     */
    public function customer(): BelongsTo
    {
        return $this->belongsTo(Customer::class);
    }

    /**
     * Get the product variant for this delivery
     */
    public function productVariant(): BelongsTo
    {
        return $this->belongsTo(ProductVariant::class);
    }

    /**
     * Get the assigned staff member
     */
    public function assignedTo(): BelongsTo
    {
        return $this->belongsTo(User::class, 'assigned_to');
    }

    /**
     * Check if delivery is completed
     */
    public function isCompleted(): bool
    {
        return DeliveryStatus::isCompleted($this->status);
    }

    /**
     * Check if delivery is successful
     */
    public function isDelivered(): bool
    {
        return $this->status === DeliveryStatus::DELIVERED;
    }

    /**
     * Get total content to be delivered
     *
     * @return float Total content (packages × content_per_package)
     */
    public function getTotalContentOrdered(): float
    {
        return $this->package_quantity * $this->productVariant->content_quantity;
    }

    /**
     * Get actual content delivered (for partial deliveries)
     *
     * @return float|null Actual content delivered, null if not yet delivered
     */
    public function getActualContentDelivered(): ?float
    {
        if ($this->delivered_package_count === null) {
            return null;
        }

        return $this->delivered_package_count * $this->productVariant->content_quantity;
    }

    /**
     * Get actual delivered amount (for partial deliveries)
     *
     * @return float Actual amount to charge
     */
    public function getActualDeliveredAmount(): float
    {
        if ($this->delivered_package_count !== null && $this->delivered_package_count != $this->package_quantity) {
            return (float) $this->unit_price * $this->delivered_package_count;
        }

        return (float) $this->total_amount;
    }

    /**
     * Check if this is a partial delivery
     *
     * @return bool True if delivered less than ordered
     */
    public function isPartialDelivery(): bool
    {
        return $this->delivered_package_count !== null
            && $this->delivered_package_count < $this->package_quantity;
    }
}
