<?php

declare(strict_types=1);

namespace App\Models;

use App\Models\Scopes\PortalOwnerContextScope;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class StockMovement extends Model
{
    use HasUuids;

    protected $fillable = [
        'business_id',
        'branch_id',
        'inventory_id',
        'movement_type',
        'reference_type',
        'reference_id',
        'package_change',         // NEW: Change in package count (+ or -)
        'package_count_before',   // NEW: Package count before movement
        'package_count_after',    // NEW: Package count after movement
        'reason',
        'created_by',
    ];

    protected $casts = [
        'package_change' => 'integer',
        'package_count_before' => 'integer',
        'package_count_after' => 'integer',
        'created_at' => 'datetime',
        'updated_at' => 'datetime',
    ];

    public $timestamps = false;

    protected static function booted(): void
    {
        static::addGlobalScope(new PortalOwnerContextScope);
        static::creating(function (StockMovement $model) {
            if (empty($model->business_id) && ! empty($model->branch_id)) {
                $branch = Branch::find($model->branch_id);
                if ($branch && isset($branch->business_id)) {
                    $model->business_id = $branch->business_id;
                }
            }
        });
    }

    /**
     * Get the branch this movement belongs to
     */
    public function branch(): BelongsTo
    {
        return $this->belongsTo(Branch::class);
    }

    /**
     * Get the inventory this movement belongs to
     */
    public function inventory(): BelongsTo
    {
        return $this->belongsTo(Inventory::class);
    }

    /**
     * Get the user who created this movement
     */
    public function createdBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    /**
     * Check if this is an inward movement
     */
    public function isInward(): bool
    {
        return $this->package_change > 0;
    }

    /**
     * Check if this is an outward movement
     */
    public function isOutward(): bool
    {
        return $this->package_change < 0;
    }

    /**
     * Get absolute package change (without sign)
     */
    public function getAbsolutePackageChange(): int
    {
        return abs($this->package_change);
    }

    /**
     * Get content change for this movement
     *
     * @return float Content change based on package change
     */
    public function getContentChange(): float
    {
        return $this->package_change * $this->inventory->productVariant->content_quantity;
    }
}
