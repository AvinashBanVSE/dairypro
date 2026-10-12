<?php

declare(strict_types=1);

namespace App\Models;

use App\Models\Scopes\PortalOwnerContextScope;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class SupplierMonthlyStatement extends Model
{
    use HasUuids;

    protected $fillable = [
        'business_id',
        'branch_id',
        'supplier_id',
        'statement_number',
        'statement_month',
        'statement_date',
        'period_start',
        'period_end',
        'opening_balance',
        'total_purchases',
        'total_payments',
        'total_adjustments',
        'closing_balance',
        'status',
        'generated_at',
        'sent_at',
        'acknowledged_at',
        'paid_at',
        'notes',
        'created_by',
    ];

    protected $casts = [
        'statement_date' => 'date',
        'period_start' => 'date',
        'period_end' => 'date',
        'opening_balance' => 'decimal:2',
        'total_purchases' => 'decimal:2',
        'total_payments' => 'decimal:2',
        'total_adjustments' => 'decimal:2',
        'closing_balance' => 'decimal:2',
        'generated_at' => 'datetime',
        'sent_at' => 'datetime',
        'acknowledged_at' => 'datetime',
        'paid_at' => 'datetime',
        'created_at' => 'datetime',
        'updated_at' => 'datetime',
    ];

    protected static function booted(): void
    {
        static::addGlobalScope(new PortalOwnerContextScope);
        static::creating(function (SupplierMonthlyStatement $model) {
            if (empty($model->business_id) && ! empty($model->branch_id)) {
                $branch = Branch::find($model->branch_id);
                if ($branch && isset($branch->business_id)) {
                    $model->business_id = $branch->business_id;
                }
            }
        });
    }

    /**
     * Get the business this statement belongs to
     */
    public function business(): BelongsTo
    {
        return $this->belongsTo(Business::class);
    }

    /**
     * Get the branch this statement belongs to
     */
    public function branch(): BelongsTo
    {
        return $this->belongsTo(Branch::class);
    }

    /**
     * Get the supplier for this statement
     */
    public function supplier(): BelongsTo
    {
        return $this->belongsTo(Supplier::class);
    }

    /**
     * Get the user who created this statement
     */
    public function createdBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    /**
     * Get all payments for this statement
     */
    public function payments(): HasMany
    {
        return $this->hasMany(SupplierMonthlyPayment::class, 'statement_id');
    }

    /**
     * Check if statement is paid
     */
    public function isPaid(): bool
    {
        return $this->status === 'paid';
    }

    /**
     * Check if statement is draft
     */
    public function isDraft(): bool
    {
        return $this->status === 'draft';
    }

    /**
     * Get total payments made against this statement
     */
    public function getTotalPayments(): float
    {
        return (float) $this->payments()->sum('amount');
    }

    /**
     * Get remaining balance
     */
    public function getRemainingBalance(): float
    {
        return (float) $this->closing_balance - $this->getTotalPayments();
    }

    /**
     * Check if statement is fully paid
     */
    public function isFullyPaid(): bool
    {
        return $this->getRemainingBalance() <= 0;
    }

    /**
     * Get status badge color
     */
    public function getStatusBadgeColor(): string
    {
        return match ($this->status) {
            'draft' => 'bg-gray-100 text-gray-800',
            'generated' => 'bg-blue-100 text-blue-800',
            'sent' => 'bg-yellow-100 text-yellow-800',
            'acknowledged' => 'bg-purple-100 text-purple-800',
            'paid' => 'bg-green-100 text-green-800',
            default => 'bg-gray-100 text-gray-800'
        };
    }

    /**
     * Get status description
     */
    public function getStatusDescription(): string
    {
        return match ($this->status) {
            'draft' => 'Draft',
            'generated' => 'Generated',
            'sent' => 'Sent to Supplier',
            'acknowledged' => 'Acknowledged',
            'paid' => 'Paid',
            default => 'Unknown'
        };
    }
}
