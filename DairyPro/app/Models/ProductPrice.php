<?php

declare(strict_types=1);

namespace App\Models;

use App\Models\Scopes\PortalOwnerContextScope;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class ProductPrice extends Model
{
    use HasUuids;

    protected $fillable = [
        'business_id',
        'branch_id',
        'product_variant_id', 'price_type', 'price',
        'effective_from', 'effective_to', 'status', 'auto_closed',
        'closed_by', 'created_by',
    ];

    protected $casts = [
        'price' => 'decimal:2',
        'auto_closed' => 'boolean',
        'effective_from' => 'date',
        'effective_to' => 'date',
    ];

    protected $attributes = [
        'auto_closed' => false,
        'status' => 'Active',
    ];

    /**
     * Boot the model and add global scopes
     */
    protected static function booted(): void
    {
        static::addGlobalScope(new PortalOwnerContextScope);
    }

    public $timestamps = false;

    /**
     * Get the branch this price belongs to
     */
    public function branch(): BelongsTo
    {
        return $this->belongsTo(Branch::class);
    }

    /**
     * Get the product variant this price belongs to
     */
    public function productVariant(): BelongsTo
    {
        return $this->belongsTo(ProductVariant::class);
    }

    /**
     * Get the user who created this price
     */
    public function createdBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    /**
     * Get the user who closed this price
     */
    public function closedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'closed_by');
    }
}
