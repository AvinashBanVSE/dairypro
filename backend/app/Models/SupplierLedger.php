<?php

declare(strict_types=1);

namespace App\Models;

use App\Models\Scopes\PortalOwnerContextScope;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class SupplierLedger extends Model
{
    use HasUuids;

    protected $table = 'supplier_ledger';

    protected $fillable = [
        'business_id',
        'branch_id',
        'supplier_id',
        'transaction_date',
        'transaction_type',
        'reference_type',
        'reference_id',
        'description',
        'debit_amount',
        'credit_amount',
        'balance',
        'notes',
        'created_by',
    ];

    protected $casts = [
        'transaction_date' => 'date',
        'debit_amount' => 'decimal:2',
        'credit_amount' => 'decimal:2',
        'balance' => 'decimal:2',
        'created_at' => 'datetime',
        'updated_at' => 'datetime',
    ];

    protected static function booted(): void
    {
        static::addGlobalScope(new PortalOwnerContextScope);
        static::creating(function (SupplierLedger $model) {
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
     * Get the supplier for this ledger entry
     */
    public function supplier(): BelongsTo
    {
        return $this->belongsTo(Supplier::class);
    }

    /**
     * Get the user who created this ledger entry
     */
    public function createdBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    /**
     * Check if this is a debit transaction
     */
    public function isDebit(): bool
    {
        return $this->debit_amount > 0;
    }

    /**
     * Check if this is a credit transaction
     */
    public function isCredit(): bool
    {
        return $this->credit_amount > 0;
    }

    /**
     * Get transaction amount (positive for debit, negative for credit)
     */
    public function getTransactionAmount(): float
    {
        return $this->debit_amount - $this->credit_amount;
    }

    /**
     * Get absolute transaction amount
     */
    public function getAbsoluteAmount(): float
    {
        return abs($this->getTransactionAmount());
    }

    /**
     * Get transaction type description
     */
    public function getTransactionTypeDescription(): string
    {
        return match ($this->transaction_type) {
            'purchase' => 'Purchase',
            'payment' => 'Payment',
            'advance' => 'Advance Payment',
            'adjustment' => 'Adjustment',
            'credit_note' => 'Credit Note',
            'debit_note' => 'Debit Note',
            default => ucfirst(str_replace('_', ' ', $this->transaction_type))
        };
    }

    /**
     * Get reference type description
     */
    public function getReferenceTypeDescription(): string
    {
        return match ($this->reference_type) {
            'purchase_order' => 'Purchase Order',
            'goods_receipt' => 'Goods Receipt',
            'payment' => 'Payment',
            'adjustment_note' => 'Adjustment Note',
            default => ucfirst(str_replace('_', ' ', $this->reference_type))
        };
    }

    /**
     * Get transaction summary
     */
    public function getTransactionSummary(): array
    {
        return [
            'transaction_type' => $this->getTransactionTypeDescription(),
            'reference_type' => $this->getReferenceTypeDescription(),
            'description' => $this->description,
            'amount' => $this->getTransactionAmount(),
            'balance' => $this->balance,
            'date' => $this->transaction_date->format('Y-m-d'),
        ];
    }
}
