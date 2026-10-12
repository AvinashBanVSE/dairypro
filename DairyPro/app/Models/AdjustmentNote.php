<?php

declare(strict_types=1);

namespace App\Models;

use App\Models\Scopes\PortalOwnerContextScope;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class AdjustmentNote extends Model
{
    use HasUuids;

    protected $fillable = [
        'business_id',
        'branch_id',
        'customer_id',
        'note_type',
        'amount',
        'reason',
        'reference_type',
        'reference_id',
        'approved_by',
    ];

    protected $casts = [
        'amount' => 'decimal:2',
        'created_at' => 'datetime',
    ];

    public $timestamps = false;

    protected static function booted(): void
    {
        static::addGlobalScope(new PortalOwnerContextScope);
        static::creating(function (AdjustmentNote $model) {
            if (empty($model->business_id) && ! empty($model->branch_id)) {
                $branch = Branch::find($model->branch_id);
                if ($branch && isset($branch->business_id)) {
                    $model->business_id = $branch->business_id;
                }
            }
        });
    }

    /**
     * Get the business this adjustment note belongs to
     */
    public function business(): BelongsTo
    {
        return $this->belongsTo(Business::class);
    }

    /**
     * Get the branch this adjustment note belongs to
     */
    public function branch(): BelongsTo
    {
        return $this->belongsTo(Branch::class);
    }

    /**
     * Get the customer this adjustment note belongs to
     */
    public function customer(): BelongsTo
    {
        return $this->belongsTo(Customer::class);
    }

    /**
     * Get the user who approved this adjustment note
     */
    public function approvedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'approved_by');
    }

    /**
     * Check if this is a credit note
     */
    public function isCredit(): bool
    {
        return $this->note_type === 'credit';
    }

    /**
     * Check if this is a debit note
     */
    public function isDebit(): bool
    {
        return $this->note_type === 'debit';
    }

    /**
     * Get the sign multiplier for amount calculations
     */
    public function getSignMultiplier(): int
    {
        return $this->isCredit() ? -1 : 1;
    }

    /**
     * Get the signed amount (negative for credit, positive for debit)
     */
    public function getSignedAmount(): float
    {
        return $this->amount * $this->getSignMultiplier();
    }
}
