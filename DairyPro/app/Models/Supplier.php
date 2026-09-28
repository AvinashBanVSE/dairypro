<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;
use App\Models\Scopes\PortalOwnerContextScope;

class Supplier extends Model
{
    use HasUuids, SoftDeletes;

    protected $fillable = [
        'business_id',
        'branch_id',
        'supplier_code',
        'name',
        'contact_person',
        'phone',
        'alternate_phone',
        'email',
        'address',
        'supplier_type',
        'payment_terms',
        'credit_days',
        'credit_limit',
        'current_balance',
        'is_active',
        'notes',
    ];

    protected $casts = [
        'credit_days' => 'integer',
        'credit_limit' => 'decimal:2',
        'current_balance' => 'decimal:2',
        'is_active' => 'boolean',
        'created_at' => 'datetime',
        'updated_at' => 'datetime',
        'deleted_at' => 'datetime',
    ];

    protected static function booted(): void
    {
        static::addGlobalScope(new PortalOwnerContextScope());
        static::creating(function (Supplier $model) {
            if (empty($model->business_id) && !empty($model->branch_id)) {
                $branch = Branch::find($model->branch_id);
                if ($branch && isset($branch->business_id)) {
                    $model->business_id = $branch->business_id;
                }
            }
        });
    }

    /**
     * Get the branch this supplier belongs to
     */
    public function branch(): BelongsTo
    {
        return $this->belongsTo(Branch::class);
    }

    /**
     * Get all purchase orders for this supplier
     */
    public function purchaseOrders(): HasMany
    {
        return $this->hasMany(PurchaseOrder::class);
    }

    /**
     * Get all goods receipts for this supplier
     */
    public function goodsReceipts(): HasMany
    {
        return $this->hasMany(GoodsReceipt::class);
    }

    /**
     * Get all payments for this supplier
     */
    public function payments(): HasMany
    {
        return $this->hasMany(SupplierPayment::class);
    }

    /**
     * Get all ledger entries for this supplier
     */
    public function ledgerEntries(): HasMany
    {
        return $this->hasMany(SupplierLedger::class);
    }

    /**
     * Get all monthly statements for this supplier
     */
    public function monthlyStatements(): HasMany
    {
        return $this->hasMany(SupplierMonthlyStatement::class);
    }

    /**
     * Get all monthly payments for this supplier
     */
    public function monthlyPayments(): HasMany
    {
        return $this->hasMany(SupplierMonthlyPayment::class);
    }

    /**
     * Check if supplier is a farmer
     */
    public function isFarmer(): bool
    {
        return $this->supplier_type === 'farmer';
    }

    /**
     * Check if supplier is a branded company
     */
    public function isBrandedCompany(): bool
    {
        return $this->supplier_type === 'branded_company';
    }

    /**
     * Check if supplier has credit terms
     */
    public function hasCreditTerms(): bool
    {
        return $this->payment_terms === 'credit';
    }

    /**
     * Check if supplier has advance payment terms
     */
    public function hasAdvancePaymentTerms(): bool
    {
        return $this->payment_terms === 'advance';
    }

    /**
     * Check if supplier is within credit limit
     */
    public function isWithinCreditLimit(): bool
    {
        if (!$this->hasCreditTerms() || !$this->credit_limit) {
            return true;
        }
        
        return abs($this->current_balance) <= $this->credit_limit;
    }

    /**
     * Get current balance (cached in suppliers table)
     */
    public function getCurrentBalance(): float
    {
        return (float) $this->current_balance;
    }

    /**
     * Recalculate balance from ledger (for verification)
     */
    public function recalculateBalance(): float
    {
        $debits = $this->ledgerEntries()->sum('debit_amount');
        $credits = $this->ledgerEntries()->sum('credit_amount');
        return $debits - $credits;
    }

    /**
     * Get total purchase amount for a period
     */
    public function getTotalPurchases($fromDate = null, $toDate = null): float
    {
        $query = $this->purchaseOrders();
        
        if ($fromDate) {
            $query->where('order_date', '>=', $fromDate);
        }
        
        if ($toDate) {
            $query->where('order_date', '<=', $toDate);
        }
        
        return (float) $query->sum('total_amount');
    }

    /**
     * Get total payments for a period
     */
    public function getTotalPayments($fromDate = null, $toDate = null): float
    {
        $query = $this->payments();
        
        if ($fromDate) {
            $query->where('payment_date', '>=', $fromDate);
        }
        
        if ($toDate) {
            $query->where('payment_date', '<=', $toDate);
        }
        
        return (float) $query->sum('amount');
    }
}
