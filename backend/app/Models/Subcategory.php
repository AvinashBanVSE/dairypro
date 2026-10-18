<?php

declare(strict_types=1);

namespace App\Models;

use App\Models\Scopes\PortalOwnerContextScope;
use App\Traits\Auditable;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

class Subcategory extends Model
{
    use Auditable, HasUuids, SoftDeletes;

    protected $fillable = ['business_id', 'branch_id', 'category_id', 'name'];

    public $timestamps = false;

    protected static function booted(): void
    {
        static::addGlobalScope(new PortalOwnerContextScope);
        static::creating(function (Subcategory $model) {
            if (empty($model->business_id) && ! empty($model->branch_id)) {
                $branch = Branch::find($model->branch_id);
                if ($branch && isset($branch->business_id)) {
                    $model->business_id = $branch->business_id;
                }
            }
        });
    }

    protected $casts = [
        'deleted_at' => 'datetime',
    ];

    /**
     * Get the business this subcategory belongs to
     */
    public function business(): BelongsTo
    {
        return $this->belongsTo(Business::class);
    }

    /**
     * Parent category
     */
    public function category(): BelongsTo
    {
        return $this->belongsTo(Category::class);
    }

    /**
     * Get the branch this subcategory belongs to
     */
    public function branch(): BelongsTo
    {
        return $this->belongsTo(Branch::class);
    }

    /**
     * Get all product variants under this subcategory
     */
    public function productVariants(): HasMany
    {
        return $this->hasMany(ProductVariant::class);
    }
}
