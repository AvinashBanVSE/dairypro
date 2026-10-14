<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Str;

class Business extends Model
{
    use HasFactory, SoftDeletes;

    protected $table = 'businesses';

    protected $fillable = [
        'business_name',
        'business_code',
        'contact_person',
        'email',
        'phone',
        'address',
        'registered_address',
        'billing_address',
        'business_type',
        'subscription_plan',
        'subscription_status',
        'trial_ends_at',
        'subscription_starts_at',
        'subscription_ends_at',
        'is_active',
        'settings',
        'gstin',
        'gst_rate',
        'pan',
        'msme_number',
        'bank_name',
        'bank_account_number',
        'bank_ifsc',
        'upi_id',
        'logo_path',
        'signature_path',
        'invoice_terms',
        'invoice_footer',
    ];

    protected $casts = [
        'settings' => 'array',
        'trial_ends_at' => 'datetime',
        'subscription_starts_at' => 'datetime',
        'subscription_ends_at' => 'datetime',
        'is_active' => 'boolean',
        'deleted_at' => 'datetime',
        'gst_rate' => 'decimal:2',
        'bank_account_number' => 'encrypted',
    ];

    protected $keyType = 'string';

    public $incrementing = false;

    /**
     * Get the route key for the model.
     */
    public function getRouteKeyName(): string
    {
        return 'id';
    }

    protected static function boot()
    {
        parent::boot();

        static::creating(function ($model) {
            if (empty($model->id)) {
                $model->id = (string) Str::uuid();
            }

            // Auto-generate business code if not provided
            if (empty($model->business_code)) {
                $model->business_code = 'BUS'.strtoupper(Str::random(6));
            }
        });
    }

    /**
     * Get all branches for this business
     */
    public function branches(): HasMany
    {
        return $this->hasMany(Branch::class);
    }

    /**
     * Get all users for this business (via branches)
     */
    public function users(): HasMany
    {
        return $this->hasMany(User::class);
    }

    /**
     * Get all customers for this business (via branches)
     */
    public function customers(): HasMany
    {
        return $this->hasMany(Customer::class);
    }

    /**
     * Get all products for this business (via branches)
     */
    public function productVariants(): HasMany
    {
        return $this->hasMany(ProductVariant::class);
    }

    /**
     * Get all subscriptions for this business (via branches)
     */
    public function subscriptions(): HasMany
    {
        return $this->hasMany(Subscription::class);
    }

    /**
     * Get all deliveries for this business (via branches)
     */
    public function deliveries(): HasMany
    {
        return $this->hasMany(Delivery::class);
    }

    /**
     * Get all inventory items for this business (via branches)
     */
    public function inventory(): HasMany
    {
        return $this->hasMany(Inventory::class);
    }

    /**
     * Get all counter sales for this business (via branches)
     */
    public function counterSales(): HasMany
    {
        return $this->hasMany(CounterSale::class);
    }

    /**
     * Get all payments for this business (via branches)
     */
    public function payments(): HasMany
    {
        return $this->hasMany(Payment::class);
    }

    /**
     * Get all invoices for this business (via branches)
     */
    public function invoices(): HasMany
    {
        return $this->hasMany(Invoice::class);
    }

    /**
     * Get all suppliers for this business (via branches)
     */
    public function suppliers(): HasMany
    {
        return $this->hasMany(Supplier::class);
    }

    /**
     * Get business owners for this business
     */
    public function businessOwners(): HasMany
    {
        return $this->users()->whereHas('roles', function ($query) {
            $query->where('role', 'business_owner');
        });
    }

    /**
     * Get active branches count
     */
    public function getActiveBranchesCountAttribute(): int
    {
        return $this->branches()->where('is_active', true)->count();
    }

    /**
     * Get total users count
     */
    public function getTotalUsersCountAttribute(): int
    {
        return $this->users()->count();
    }

    /**
     * Get total customers count
     */
    public function getTotalCustomersCountAttribute(): int
    {
        return $this->customers()->count();
    }

    /**
     * Check if business is on trial
     */
    public function isOnTrial(): bool
    {
        return $this->subscription_status === 'trial' &&
               $this->trial_ends_at &&
               $this->trial_ends_at->isFuture();
    }

    /**
     * Check if business subscription is active
     */
    public function hasActiveSubscription(): bool
    {
        return in_array($this->subscription_status, ['active', 'trial']) &&
               ($this->subscription_status === 'trial' ? $this->isOnTrial() : true);
    }

    /**
     * Get days remaining in trial
     */
    public function trialDaysRemaining(): int
    {
        if (! $this->isOnTrial()) {
            return 0;
        }

        return max(0, (int) now()->diffInDays($this->trial_ends_at, false));
    }

    /**
     * Scope for active businesses
     */
    public function scopeActive($query)
    {
        return $query->where('is_active', true);
    }

    /**
     * Scope for businesses with active subscriptions
     */
    public function scopeWithActiveSubscription($query)
    {
        return $query->where(function ($query) {
            $query->where('subscription_status', 'active')
                ->orWhere(function ($query) {
                    $query->where('subscription_status', 'trial')
                        ->where('trial_ends_at', '>', now());
                });
        });
    }

    /**
     * Get business statistics
     */
    public function getStatistics(): array
    {
        return [
            'total_branches' => $this->branches()->count(),
            'active_branches' => $this->branches()->where('is_active', true)->count(),
            'total_users' => $this->users()->count(),
            'active_users' => $this->users()->where('is_active', true)->count(),
            'total_customers' => $this->customers()->count(),
            'active_customers' => $this->customers()->where('is_active', true)->count(),
            'total_products' => $this->productVariants()->count(),
            'active_subscriptions' => $this->subscriptions()->where('is_active', true)->count(),
            'subscription_status' => $this->subscription_status,
            'trial_days_remaining' => $this->trialDaysRemaining(),
        ];
    }

    /**
     * Get GSTIN with fallback to legacy settings JSON.
     */
    public function getGstin(): ?string
    {
        return $this->gstin ?? $this->settings['gstin'] ?? null;
    }

    /**
     * Get GST rate with fallback to legacy settings JSON.
     */
    public function getGstRate(): ?float
    {
        if ($this->gst_rate !== null) {
            return (float) $this->gst_rate;
        }

        if (isset($this->settings['gst_rate']) && $this->settings['gst_rate'] !== '') {
            return (float) $this->settings['gst_rate'];
        }

        return null;
    }

    /**
     * Check whether the business has a registered GSTIN.
     */
    public function hasGstin(): bool
    {
        return ! empty($this->getGstin());
    }

    /**
     * Get UPI ID with fallback to legacy settings JSON.
     */
    public function getUpiId(): ?string
    {
        return $this->upi_id ?? $this->settings['upi'] ?? null;
    }

    /**
     * Get bank details as an array with fallback to legacy settings JSON.
     */
    public function getBankDetails(): array
    {
        if ($this->bank_name || $this->bank_account_number || $this->bank_ifsc) {
            return [
                'name' => $this->bank_name,
                'account' => $this->bank_account_number,
                'ifsc' => $this->bank_ifsc,
            ];
        }

        return $this->settings['bank'] ?? [];
    }

    /**
     * Get billing address (fall back to registered address, then general address).
     */
    public function getBillingAddress(): ?string
    {
        return $this->billing_address ?? $this->registered_address ?? $this->address ?? null;
    }

    /**
     * Get invoice terms with fallback to legacy settings JSON.
     */
    public function getInvoiceTerms(): ?string
    {
        return $this->invoice_terms ?? $this->settings['invoice_terms'] ?? null;
    }

    /**
     * Get invoice footer with fallback to legacy settings JSON.
     */
    public function getInvoiceFooter(): ?string
    {
        return $this->invoice_footer ?? $this->settings['invoice_footer'] ?? null;
    }

    /**
     * Get public URL for the business logo.
     */
    public function getLogoUrl(): ?string
    {
        return $this->logo_path ? asset('storage/'.$this->logo_path) : null;
    }

    /**
     * Get public URL for the authorized signature/stamp.
     */
    public function getSignatureUrl(): ?string
    {
        return $this->signature_path ? asset('storage/'.$this->signature_path) : null;
    }

    /**
     * Check whether the business profile has payment information.
     */
    public function hasPaymentDetails(): bool
    {
        return ! empty($this->getUpiId()) || ! empty($this->bank_name);
    }
}
