<?php

declare(strict_types=1);

namespace App\Models;

use App\Models\Scopes\PortalOwnerContextScope;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class CounterSaleItem extends Model
{
    use HasUuids;

    protected $fillable = [
        'business_id',
        'branch_id',
        'counter_sale_id',
        'product_variant_id',
        'package_quantity',    // NEW: Integer count of packages sold
        'unit_price',
        'total_amount',
    ];

    protected $casts = [
        'package_quantity' => 'integer',    // NEW: Always integer
        'unit_price' => 'decimal:2',
        'total_amount' => 'decimal:2',
        'created_at' => 'datetime',
    ];

    public $timestamps = false;

    protected static function booted(): void
    {
        static::addGlobalScope(new PortalOwnerContextScope);
    }

    /**
     * Get the branch this item belongs to
     */
    public function branch(): BelongsTo
    {
        return $this->belongsTo(Branch::class);
    }

    /**
     * Get the counter sale this item belongs to
     */
    public function counterSale(): BelongsTo
    {
        return $this->belongsTo(CounterSale::class);
    }

    /**
     * Get the product variant for this item
     */
    public function productVariant(): BelongsTo
    {
        return $this->belongsTo(ProductVariant::class);
    }

    /**
     * Get total content sold
     *
     * @return float Total content (packages × content_per_package)
     */
    public function getTotalContentSold(): float
    {
        return $this->package_quantity * $this->productVariant->content_quantity;
    }
}
