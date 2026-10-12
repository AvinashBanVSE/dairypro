<?php

declare(strict_types=1);

namespace App\Models;

use App\Models\Scopes\PortalOwnerContextScope;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Inventory extends Model
{
    use HasFactory, HasUuids;

    protected $table = 'inventory';

    protected $fillable = [
        'business_id',
        'branch_id',
        'product_variant_id',
        'package_count',       // NEW: Integer count of physical packages
        'last_updated_at',
    ];

    protected $casts = [
        'package_count' => 'integer',
        'last_updated_at' => 'datetime',
    ];

    public $timestamps = false;

    protected static function booted(): void
    {
        static::addGlobalScope(new PortalOwnerContextScope);
        static::creating(function (Inventory $model) {
            if (empty($model->business_id) && ! empty($model->branch_id)) {
                $branch = Branch::find($model->branch_id);
                if ($branch && isset($branch->business_id)) {
                    $model->business_id = $branch->business_id;
                }
            }
        });
    }

    /**
     * Get the branch this inventory belongs to
     */
    public function branch(): BelongsTo
    {
        return $this->belongsTo(Branch::class);
    }

    /**
     * Get the product variant for this inventory
     */
    public function productVariant(): BelongsTo
    {
        return $this->belongsTo(ProductVariant::class);
    }

    /**
     * Get all stock movements for this inventory
     */
    public function stockMovements(): HasMany
    {
        return $this->hasMany(StockMovement::class);
    }

    /**
     * Get total content available (packages × content_per_package)
     *
     * @return float Total content available (e.g., 100 packages of 1L = 100.0 liters)
     */
    public function getTotalContentAvailable(): float
    {
        return $this->package_count * $this->productVariant->content_quantity;
    }

    /**
     * Check if sufficient packages are available
     *
     * @param  int  $requiredPackages  Number of packages needed
     * @return bool True if stock is sufficient
     */
    public function hasSufficientPackages(int $requiredPackages): bool
    {
        return $this->package_count >= $requiredPackages;
    }

    /**
     * Check if sufficient content is available (based on package calculation)
     *
     * @param  float  $requiredContent  Amount of content needed
     * @return bool True if sufficient packages exist to provide required content
     */
    public function hasSufficientContent(float $requiredContent): bool
    {
        $availableContent = $this->getTotalContentAvailable();

        return $availableContent >= $requiredContent;
    }

    /**
     * Calculate how many packages are needed for desired content
     *
     * @param  float  $contentRequired  Amount of content needed
     * @return int Number of packages needed (rounded up)
     */
    public function getPackagesNeededForContent(float $contentRequired): int
    {
        return $this->productVariant->getPackagesNeededForContent($contentRequired);
    }

    /**
     * Get stock status based on package count
     *
     * @return string Status: 'out_of_stock', 'low', 'medium', 'high'
     */
    public function getStockStatus(): string
    {
        return match (true) {
            $this->package_count === 0 => 'out_of_stock',
            $this->package_count <= 10 => 'low',
            $this->package_count <= 50 => 'medium',
            default => 'high',
        };
    }

    /**
     * Get detailed stock information
     *
     * @return array Stock information with packages and content
     */
    public function getStockInfo(): array
    {
        return [
            'package_count' => $this->package_count,
            'total_content' => $this->getTotalContentAvailable(),
            'content_unit' => $this->productVariant->content_unit,
            'status' => $this->getStockStatus(),
        ];
    }
}
