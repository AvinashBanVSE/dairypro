<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\SoftDeletes;
use App\Models\Scopes\PortalOwnerContextScope;
use App\Traits\Auditable;

class Brand extends Model
{
    use HasUuids, SoftDeletes, Auditable;

    protected $fillable = ['business_id', 'branch_id', 'name'];
    public $timestamps = false;

    protected static function booted(): void
    {
        static::addGlobalScope(new PortalOwnerContextScope());
        static::creating(function (Brand $model) {
            if (empty($model->business_id) && !empty($model->branch_id)) {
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
     * Get the business this brand belongs to
     */
    public function business(): BelongsTo
    {
        return $this->belongsTo(Business::class);
    }

    /**
     * Get the branch this brand belongs to
     */
    public function branch(): BelongsTo
    {
        return $this->belongsTo(Branch::class);
    }

    /**
     * Get all categories associated with this brand (Many-to-Many)
     */
    public function categories(): BelongsToMany
    {
        return $this->belongsToMany(Category::class, 'brand_categories')
                    ->withPivot('branch_id', 'business_id', 'created_at');
    }
}
