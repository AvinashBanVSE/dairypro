<?php

declare(strict_types=1);

namespace App\Models;

use App\Models\Scopes\PortalOwnerContextScope;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

class ProductVariant extends Model
{
    use HasFactory, HasUuids, SoftDeletes;

    protected $fillable = [
        'business_id',
        'branch_id',
        'subcategory_id',
        'sku',
        'name',
        'packaging_type',
        'content_quantity',    // NEW: Clear name for what's IN one package
        'content_unit',        // NEW: Unit of measurement for content
        'hsn_code',
        'gst_rate',            // GST rate as a percentage (e.g. 5.00 for 5%)
        'reorder_level',       // Minimum stock level for alerts
        'is_active',
    ];

    protected $casts = [
        'is_active' => 'boolean',
        'content_quantity' => 'decimal:3',
        'gst_rate' => 'decimal:2',
        'reorder_level' => 'integer',
        'deleted_at' => 'datetime',
    ];

    /**
     * Boot the model and add global scopes
     */
    protected static function booted(): void
    {
        static::addGlobalScope(new PortalOwnerContextScope);
    }

    /**
     * Business this product belongs to
     */
    public function business(): BelongsTo
    {
        return $this->belongsTo(Business::class);
    }

    /**
     * Subcategory this product belongs to
     */
    public function subcategory(): BelongsTo
    {
        return $this->belongsTo(Subcategory::class);
    }

    /**
     * Branch this product belongs to
     */
    public function branch(): BelongsTo
    {
        return $this->belongsTo(Branch::class);
    }

    /**
     * Get all subscriptions for this product
     */
    public function subscriptions(): HasMany
    {
        return $this->hasMany(Subscription::class);
    }

    /**
     * Get all deliveries for this product
     */
    public function deliveries(): HasMany
    {
        return $this->hasMany(Delivery::class);
    }

    /**
     * Get all prices for this product
     */
    public function prices(): HasMany
    {
        return $this->hasMany(ProductPrice::class);
    }

    /**
     * Get all history records for this product
     */
    public function history(): HasMany
    {
        return $this->hasMany(ProductVariantHistory::class)->orderBy('created_at', 'desc');
    }

    /**
     * Get full display name with content specification
     * Example: "Amul Fresh Milk (1.0L) - Pouch"
     */
    public function getFullDisplayName(): string
    {
        $contentDisplay = $this->content_quantity.$this->getContentUnitShort();
        $packaging = $this->packaging_type ? ' - '.ucfirst($this->packaging_type) : '';

        return "{$this->name} ({$contentDisplay}){$packaging}";
    }

    /**
     * Get short form of content unit (L, ML, KG, G)
     */
    public function getContentUnitShort(): string
    {
        return match ($this->content_unit) {
            'liter' => 'L',
            'milliliter' => 'ML',
            'kilogram' => 'KG',
            'gram' => 'G',
            default => strtoupper($this->content_unit),
        };
    }

    /**
     * Calculate total content for given number of packages
     *
     * @param  int  $packageCount  Number of packages
     * @return float Total content (e.g., 10 packages of 1L = 10.0 liters)
     */
    public function calculateTotalContent(int $packageCount): float
    {
        return $packageCount * $this->content_quantity;
    }

    /**
     * Calculate how many packages are needed for desired content amount
     * Always rounds UP to ensure sufficient quantity
     *
     * @param  float  $desiredContent  Amount of content needed
     * @return int Number of packages needed (rounded up)
     */
    public function getPackagesNeededForContent(float $desiredContent): int
    {
        if ($this->content_quantity <= 0) {
            throw new \Exception("Invalid content_quantity: {$this->content_quantity}");
        }

        return (int) ceil($desiredContent / $this->content_quantity);
    }

    /**
     * Check if this product has valid content specification
     */
    public function hasValidContentSpecification(): bool
    {
        return $this->content_quantity > 0 && ! empty($this->content_unit);
    }
}
