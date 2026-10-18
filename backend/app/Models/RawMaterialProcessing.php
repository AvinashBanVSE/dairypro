<?php

declare(strict_types=1);

namespace App\Models;

use App\Models\Scopes\PortalOwnerContextScope;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

class RawMaterialProcessing extends Model
{
    use HasUuids, SoftDeletes;

    protected $fillable = [
        'business_id',
        'branch_id',
        'goods_receipt_id',
        'raw_material_type',
        'raw_quantity',
        'raw_unit',
        'processing_date',
        'wastage_quantity',
        'wastage_percentage',
        'wastage_reason',
        'processing_notes',
        'processed_by',
    ];

    protected $casts = [
        'raw_quantity' => 'decimal:3',
        'processing_date' => 'date',
        'wastage_quantity' => 'decimal:3',
        'wastage_percentage' => 'decimal:2',
        'created_at' => 'datetime',
        'updated_at' => 'datetime',
        'deleted_at' => 'datetime',
    ];

    protected static function booted(): void
    {
        static::addGlobalScope(new PortalOwnerContextScope);
        static::creating(function (RawMaterialProcessing $model) {
            if (empty($model->business_id) && ! empty($model->branch_id)) {
                $branch = Branch::find($model->branch_id);
                if ($branch && isset($branch->business_id)) {
                    $model->business_id = $branch->business_id;
                }
            }
        });
    }

    /**
     * Get the business this processing belongs to
     */
    public function business(): BelongsTo
    {
        return $this->belongsTo(Business::class);
    }

    /**
     * Get the branch this processing belongs to
     */
    public function branch(): BelongsTo
    {
        return $this->belongsTo(Branch::class);
    }

    /**
     * Get the goods receipt this processing belongs to
     */
    public function goodsReceipt(): BelongsTo
    {
        return $this->belongsTo(GoodsReceipt::class);
    }

    /**
     * Get the user who processed the raw materials
     */
    public function processedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'processed_by');
    }

    /**
     * Get all output products from this processing
     */
    public function outputs(): HasMany
    {
        return $this->hasMany(RawMaterialProcessingOutput::class);
    }

    /**
     * Get total output quantity
     */
    public function getTotalOutputQuantity(): float
    {
        return (float) $this->outputs()->sum('output_quantity');
    }

    /**
     * Get total output quantity by unit
     */
    public function getTotalOutputQuantityByUnit(): array
    {
        return $this->outputs()
            ->selectRaw('unit, SUM(output_quantity) as total_quantity')
            ->groupBy('unit')
            ->pluck('total_quantity', 'unit')
            ->toArray();
    }

    /**
     * Get effective raw material used (after wastage)
     */
    public function getEffectiveRawQuantity(): float
    {
        return $this->raw_quantity - $this->wastage_quantity;
    }

    /**
     * Get conversion efficiency percentage
     */
    public function getConversionEfficiency(): float
    {
        if ($this->raw_quantity == 0) {
            return 0;
        }

        return (($this->raw_quantity - $this->wastage_quantity) / $this->raw_quantity) * 100;
    }

    /**
     * Get total output products count
     */
    public function getOutputProductsCount(): int
    {
        return $this->outputs()->count();
    }

    /**
     * Get output products summary
     */
    public function getOutputProductsSummary(): array
    {
        return $this->outputs()
            ->with('productVariant')
            ->get()
            ->map(function ($output) {
                return [
                    'product_name' => $output->productVariant->name ?? 'Unknown',
                    'quantity' => $output->output_quantity,
                    'unit' => $output->unit,
                    'conversion_rate' => $output->conversion_rate,
                ];
            })
            ->toArray();
    }

    /**
     * Check if processing has wastage
     */
    public function hasWastage(): bool
    {
        return $this->wastage_quantity > 0;
    }

    /**
     * Get wastage percentage
     */
    public function getWastagePercentage(): float
    {
        if ($this->raw_quantity == 0) {
            return 0;
        }

        return ($this->wastage_quantity / $this->raw_quantity) * 100;
    }

    /**
     * Get raw material type in human readable format
     */
    public function getRawMaterialTypeDisplay(): string
    {
        return ucfirst(str_replace('_', ' ', $this->raw_material_type));
    }

    /**
     * Get processing summary
     */
    public function getProcessingSummary(): array
    {
        return [
            'raw_material_type' => $this->getRawMaterialTypeDisplay(),
            'raw_quantity' => $this->raw_quantity,
            'raw_unit' => $this->raw_unit,
            'wastage_quantity' => $this->wastage_quantity,
            'wastage_percentage' => $this->getWastagePercentage(),
            'effective_quantity' => $this->getEffectiveRawQuantity(),
            'output_products_count' => $this->getOutputProductsCount(),
            'total_output_quantity' => $this->getTotalOutputQuantity(),
            'conversion_efficiency' => $this->getConversionEfficiency(),
        ];
    }
}
