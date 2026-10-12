<?php

declare(strict_types=1);

namespace App\Models;

use App\Enums\InvoiceStatus;
use App\Models\Scopes\PortalOwnerContextScope;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Invoice extends Model
{
    use HasUuids;

    protected $fillable = [
        'business_id',
        'branch_id',
        'customer_id',
        'invoice_number',
        'invoice_month',
        'billing_period_start',
        'billing_period_end',
        'total_amount',
        'tax_amount',
        'gst_rate',
        'paid_amount',
        'balance',
        'status',
        'issued_at',
        'due_date',
    ];

    protected $casts = [
        'billing_period_start' => 'date',
        'billing_period_end' => 'date',
        'total_amount' => 'decimal:2',
        'tax_amount' => 'decimal:2',
        'gst_rate' => 'decimal:2',
        'paid_amount' => 'decimal:2',
        'balance' => 'decimal:2',
        'issued_at' => 'datetime',
        'due_date' => 'date',
        'created_at' => 'datetime',
        'updated_at' => 'datetime',
    ];

    protected static function booted(): void
    {
        static::addGlobalScope(new PortalOwnerContextScope);

        // business_id must be explicitly set by controllers
        // This ensures proper multi-tenancy enforcement at the application layer
    }

    /**
     * Get the business this invoice belongs to
     */
    public function business(): BelongsTo
    {
        return $this->belongsTo(Business::class);
    }

    /**
     * Get the branch this invoice belongs to
     */
    public function branch(): BelongsTo
    {
        return $this->belongsTo(Branch::class);
    }

    /**
     * Get the customer this invoice belongs to
     */
    public function customer(): BelongsTo
    {
        return $this->belongsTo(Customer::class);
    }

    /**
     * Get all items for this invoice
     */
    public function items(): HasMany
    {
        return $this->hasMany(InvoiceItem::class);
    }

    /**
     * Alias for items relation to support 'invoiceItems' naming used by controllers
     */
    public function invoiceItems(): HasMany
    {
        return $this->hasMany(InvoiceItem::class);
    }

    /**
     * Check if invoice is fully paid
     */
    public function isFullyPaid(): bool
    {
        return $this->status === InvoiceStatus::PAID;
    }

    /**
     * Check if invoice is overdue
     */
    public function isOverdue(): bool
    {
        return $this->due_date && $this->due_date < now()->toDateString() && ! $this->isFullyPaid();
    }

    /**
     * Get remaining balance
     */
    public function getRemainingBalance(): float
    {
        return $this->total_amount - $this->paid_amount;
    }
}
