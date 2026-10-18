<?php

declare(strict_types=1);

namespace App\Models;

use App\Models\Scopes\PortalOwnerContextScope;
use App\Traits\Auditable;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class BrandCategory extends Model
{
    use Auditable, HasUuids;

    protected $fillable = ['brand_id', 'category_id', 'branch_id', 'business_id'];

    // Override to use only created_at (no updated_at)
    const UPDATED_AT = null;

    /**
     * Boot the model and apply global scopes
     */
    protected static function booted(): void
    {
        // Apply portal owner context scope for business/branch isolation
        static::addGlobalScope(new PortalOwnerContextScope);

        // Auto-fill business_id from branch if not provided
        static::creating(function (BrandCategory $model) {
            if (empty($model->business_id) && ! empty($model->branch_id)) {
                $branch = Branch::find($model->branch_id);
                if ($branch && isset($branch->business_id)) {
                    $model->business_id = $branch->business_id;
                }
            }
        });
    }

    /**
     * Get the brand that owns this association
     */
    public function brand(): BelongsTo
    {
        return $this->belongsTo(Brand::class);
    }

    /**
     * Get the category that owns this association
     */
    public function category(): BelongsTo
    {
        return $this->belongsTo(Category::class);
    }

    /**
     * Get the branch this association belongs to
     */
    public function branch(): BelongsTo
    {
        return $this->belongsTo(Branch::class);
    }

    /**
     * Get the business this association belongs to
     */
    public function business(): BelongsTo
    {
        return $this->belongsTo(Business::class);
    }
}
