<?php

declare(strict_types=1);

namespace App\Models;

use App\Models\Scopes\PortalOwnerContextScope;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class CustomerLedger extends Model
{
    use HasUuids;

    protected $table = 'customer_ledger';

    protected $fillable = [
        'business_id',
        'branch_id',
        'customer_id',
        'transaction_date',
        'transaction_type',
        'reference_type',
        'reference_id',
        'description',
        'debit_amount',
        'credit_amount',
        'balance',
    ];

    protected $casts = [
        'transaction_date' => 'date',
        'debit_amount' => 'decimal:2',
        'credit_amount' => 'decimal:2',
        'balance' => 'decimal:2',
        'created_at' => 'datetime',
    ];

    public $timestamps = false;

    protected static function booted(): void
    {
        static::addGlobalScope(new PortalOwnerContextScope);
        static::creating(function (CustomerLedger $model) {
            if (empty($model->business_id) && ! empty($model->branch_id)) {
                $branch = Branch::find($model->branch_id);
                if ($branch && isset($branch->business_id)) {
                    $model->business_id = $branch->business_id;
                }
            }
        });
    }

    /**
     * Get the business this ledger entry belongs to
     */
    public function business(): BelongsTo
    {
        return $this->belongsTo(Business::class);
    }

    /**
     * Get the branch this ledger entry belongs to
     */
    public function branch(): BelongsTo
    {
        return $this->belongsTo(Branch::class);
    }

    /**
     * Get the customer this ledger entry belongs to
     */
    public function customer(): BelongsTo
    {
        return $this->belongsTo(Customer::class);
    }

    /**
     * Check if this is a debit entry
     */
    public function isDebit(): bool
    {
        return $this->debit_amount > 0;
    }

    /**
     * Check if this is a credit entry
     */
    public function isCredit(): bool
    {
        return $this->credit_amount > 0;
    }

    /**
     * Get the net amount (debit - credit)
     */
    public function getNetAmount(): float
    {
        return $this->debit_amount - $this->credit_amount;
    }
}
