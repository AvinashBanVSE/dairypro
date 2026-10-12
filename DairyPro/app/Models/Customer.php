<?php

declare(strict_types=1);

namespace App\Models;

use App\Models\Scopes\PortalOwnerContextScope;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

class Customer extends Model
{
    use HasFactory, HasUuids, SoftDeletes;

    protected $fillable = [
        'business_id',
        'branch_id',
        'customer_code',
        'name',
        'phone',
        'alternate_phone',
        'address',
        'latitude',
        'longitude',
        'customer_type',
        'current_balance',
        'is_active',
        'join_date',
    ];

    protected $casts = [
        'latitude' => 'decimal:8',
        'longitude' => 'decimal:8',
        'current_balance' => 'decimal:2',
        'is_active' => 'boolean',
        'join_date' => 'date',
        'created_at' => 'datetime',
        'updated_at' => 'datetime',
        'deleted_at' => 'datetime',
    ];

    /**
     * Boot the model and add global scopes
     */
    protected static function booted(): void
    {
        static::addGlobalScope(new PortalOwnerContextScope);
    }

    /**
     * Get the branch this customer belongs to
     */
    public function branch(): BelongsTo
    {
        return $this->belongsTo(Branch::class);
    }

    /**
     * Get the business this customer belongs to
     */
    public function business(): BelongsTo
    {
        return $this->belongsTo(Business::class);
    }

    /**
     * Get all subscriptions for this customer
     */
    public function subscriptions(): HasMany
    {
        return $this->hasMany(Subscription::class);
    }

    /**
     * Get all deliveries for this customer
     */
    public function deliveries(): HasMany
    {
        return $this->hasMany(Delivery::class);
    }

    /**
     * Get all counter sales for this customer
     */
    public function counterSales(): HasMany
    {
        return $this->hasMany(CounterSale::class);
    }

    /**
     * Get all ledger entries for this customer
     */
    public function ledgerEntries(): HasMany
    {
        return $this->hasMany(CustomerLedger::class);
    }

    /**
     * Get all payments for this customer
     */
    public function payments(): HasMany
    {
        return $this->hasMany(Payment::class);
    }

    /**
     * Get all invoices for this customer
     */
    public function invoices(): HasMany
    {
        return $this->hasMany(Invoice::class);
    }

    /**
     * Get all history entries for this customer
     */
    public function history(): HasMany
    {
        return $this->hasMany(CustomerHistory::class)->latest();
    }

    /**
     * Get current balance (cached in customers table)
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
     * Check if customer is wholesale
     */
    public function isWholesale(): bool
    {
        return $this->customer_type === 'wholesale';
    }

    /**
     * Check if customer is retail
     */
    public function isRetail(): bool
    {
        return $this->customer_type === 'retail';
    }
}
