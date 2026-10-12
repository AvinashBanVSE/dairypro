<?php

declare(strict_types=1);

namespace App\Models;

use App\Models\Scopes\PortalOwnerContextScope;
use App\Traits\Auditable;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

class Category extends Model
{
    use Auditable, HasUuids, SoftDeletes;

    protected $fillable = ['business_id', 'branch_id', 'name'];

    public $timestamps = false;

    protected static function booted(): void
    {
        static::addGlobalScope(new PortalOwnerContextScope);
        static::creating(function (Category $model) {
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
     * Get the business this category belongs to
     */
    public function business(): BelongsTo
    {
        return $this->belongsTo(Business::class);
    }

    /**
     * Get all brands associated with this category (Many-to-Many)
     */
    public function brands(): BelongsToMany
    {
        return $this->belongsToMany(Brand::class, 'brand_categories')
            ->withPivot('branch_id', 'business_id', 'created_at');
    }

    /**
     * Get the branch this category belongs to
     */
    public function branch(): BelongsTo
    {
        return $this->belongsTo(Branch::class);
    }

    /**
     * Get all subcategories under this category
     */
    public function subcategories(): HasMany
    {
        return $this->hasMany(Subcategory::class);
    }
}
