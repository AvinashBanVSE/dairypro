<?php

declare(strict_types=1);

namespace App\Models;

use App\Models\Scopes\PortalOwnerContextScope;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class SupplierMonthlyPayment extends Model
{
    use HasUuids;

    protected $fillable = [
        'business_id',
        'branch_id',
        'supplier_id',
        'statement_id',
        'payment_number',
        'payment_date',
        'amount',
        'payment_method',
        'reference_number',
        'notes',
        'recorded_by',
    ];

    protected $casts = [
        'payment_date' => 'date',
        'amount' => 'decimal:2',
        'created_at' => 'datetime',
        'updated_at' => 'datetime',
    ];

    protected static function booted(): void
    {
        static::addGlobalScope(new PortalOwnerContextScope);
        static::creating(function (SupplierMonthlyPayment $model) {
            if (empty($model->business_id) && ! empty($model->branch_id)) {
                $branch = Branch::find($model->branch_id);
                if ($branch && isset($branch->business_id)) {
                    $model->business_id = $branch->business_id;
                }
            }
        });
    }

    /**
     * Get the business this payment belongs to
     */
    public function business(): BelongsTo
    {
        return $this->belongsTo(Business::class);
    }

    /**
     * Get the branch this payment belongs to
     */
    public function branch(): BelongsTo
    {
        return $this->belongsTo(Branch::class);
    }

    /**
     * Get the supplier for this payment
     */
    public function supplier(): BelongsTo
    {
        return $this->belongsTo(Supplier::class);
    }

    /**
     * Get the statement this payment is for
     */
    public function statement(): BelongsTo
    {
        return $this->belongsTo(SupplierMonthlyStatement::class, 'statement_id');
    }

    /**
     * Get the user who recorded this payment
     */
    public function recordedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'recorded_by');
    }

    /**
     * Get payment method description
     */
    public function getPaymentMethodDescription(): string
    {
        return match ($this->payment_method) {
            'cash' => 'Cash',
            'upi' => 'UPI',
            'card' => 'Card',
            'cheque' => 'Cheque',
            'bank_transfer' => 'Bank Transfer',
            default => ucfirst($this->payment_method)
        };
    }

    /**
     * Get payment method badge color
     */
    public function getPaymentMethodBadgeColor(): string
    {
        return match ($this->payment_method) {
            'cash' => 'bg-green-100 text-green-800',
            'upi' => 'bg-blue-100 text-blue-800',
            'card' => 'bg-purple-100 text-purple-800',
            'cheque' => 'bg-yellow-100 text-yellow-800',
            'bank_transfer' => 'bg-gray-100 text-gray-800',
            default => 'bg-gray-100 text-gray-800'
        };
    }
}
