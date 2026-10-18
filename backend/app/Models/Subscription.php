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
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Request;

class Subscription extends Model
{
    use HasFactory, HasUuids, SoftDeletes;

    protected $fillable = [
        'business_id',
        'branch_id',
        'customer_id',
        'product_variant_id',
        'package_quantity',    // NEW: Integer count of packages per delivery
        'billing_type',
        'delivery_schedule_type',
        'delivery_base_type',
        'interval_days',
        'last_delivery_date',
        'next_delivery_date',
        'price_type',
        'delivery_slot',
        'delivery_days',
        'excluded_dates',
        'start_date',
        'end_date',
        'auto_renew',
        'is_active',
        'is_paused',
        'pause_start_date',
        'pause_end_date',
    ];

    protected $casts = [
        'package_quantity' => 'integer',    // NEW: Always integer
        'interval_days' => 'integer',
        'delivery_days' => 'array',
        'excluded_dates' => 'array',
        'start_date' => 'date',
        'end_date' => 'date',
        'last_delivery_date' => 'date',
        'next_delivery_date' => 'date',
        'pause_start_date' => 'date',
        'pause_end_date' => 'date',
        'auto_renew' => 'boolean',
        'is_active' => 'boolean',
        'is_paused' => 'boolean',
        'created_at' => 'datetime',
        'updated_at' => 'datetime',
        'deleted_at' => 'datetime',
    ];

    /**
     * Boot the model and add global scopes
     */
    protected static function booted(): void
    {
        // Re-enabled for consistent multi-tenancy filtering
        static::addGlobalScope(new PortalOwnerContextScope);
    }

    /**
     * Get the business this subscription belongs to
     */
    public function business(): BelongsTo
    {
        return $this->belongsTo(Business::class);
    }

    /**
     * Get the branch this subscription belongs to
     */
    public function branch(): BelongsTo
    {
        return $this->belongsTo(Branch::class);
    }

    /**
     * Get the customer for this subscription
     */
    public function customer(): BelongsTo
    {
        return $this->belongsTo(Customer::class);
    }

    /**
     * Get the product variant for this subscription
     */
    public function productVariant(): BelongsTo
    {
        return $this->belongsTo(ProductVariant::class);
    }

    /**
     * Get all deliveries for this subscription
     */
    public function deliveries(): HasMany
    {
        return $this->hasMany(Delivery::class);
    }

    /**
     * Get all logs for this subscription
     */
    public function logs(): HasMany
    {
        return $this->hasMany(SubscriptionLog::class);
    }

    /**
     * Check if subscription is currently active
     */
    public function isCurrentlyActive(): bool
    {
        if (! $this->is_active) {
            return false;
        }

        $today = now()->toDateString();
        $startDate = $this->start_date ? $this->start_date->toDateString() : null;
        $endDate = $this->end_date ? $this->end_date->toDateString() : null;

        // Normalize to date strings before comparing so 'date' casts (Carbon)
        // don't produce false "future" results on the boundary date itself.
        if ($startDate && $startDate > $today) {
            return false;
        }

        if ($endDate && $endDate < $today) {
            return false;
        }

        return true;
    }

    /**
     * Check if subscription is currently active and not paused
     */
    public function isActiveAndNotPaused(): bool
    {
        if (! $this->is_active || $this->is_paused) {
            return false;
        }

        $today = now()->toDateString();
        $startDate = $this->start_date ? $this->start_date->toDateString() : null;
        $endDate = $this->end_date ? $this->end_date->toDateString() : null;

        // Same date-string normalization as isCurrentlyActive() to avoid
        // Carbon 'date' casts making the boundary date look like the future.
        if ($startDate && $startDate > $today) {
            return false;
        }

        if ($endDate && $endDate < $today) {
            return false;
        }

        return true;
    }

    /**
     * Check if delivery is scheduled for a specific date
     *
     * Schedule Types:
     * - daily: Every day
     * - alternate: Every other day from start_date (date-based)
     * - interval: Every N days from start_date (date-based)
     * - weekly_once/twice/thrice/custom: Specific weekdays (day-based)
     */
    public function isScheduledForDate(\Carbon\Carbon $date): bool
    {
        if (! $this->isCurrentlyActive()) {
            return false;
        }

        // Check excluded dates first
        $excludedDates = $this->excluded_dates ?? [];
        if (in_array($date->toDateString(), $excludedDates)) {
            return false;
        }

        // Handle different schedule types
        switch ($this->delivery_schedule_type) {
            case 'daily':
                return true;

            case 'alternate':
                // Calculate days from start_date (date-based)
                $startDate = \Carbon\Carbon::parse($this->start_date);
                $daysDiff = $startDate->diffInDays($date);

                return $daysDiff % 2 === 0;

            case 'interval':
                // Calculate days from start_date using interval_days (date-based)
                $startDate = \Carbon\Carbon::parse($this->start_date);
                $intervalDays = $this->interval_days ?? 3;
                $daysDiff = $startDate->diffInDays($date);

                return $daysDiff % $intervalDays === 0;

            case 'weekly_once':
            case 'weekly_twice':
            case 'weekly_thrice':
            case 'custom':
            default:
                // Use delivery_days JSON (day-based)
                // Use full day name format to match database storage
                $dayOfWeekFull = strtolower($date->format('l')); // 'monday', 'tuesday', etc.
                $deliveryDays = $this->delivery_days ?? [];

                // Normalize short keys (mon, tue) to full keys (monday, tuesday) if needed
                $map = [
                    'mon' => 'monday', 'tue' => 'tuesday', 'wed' => 'wednesday',
                    'thu' => 'thursday', 'fri' => 'friday', 'sat' => 'saturday', 'sun' => 'sunday',
                ];
                $normalized = [];
                foreach ($deliveryDays as $k => $v) {
                    $key = strtolower($k);
                    $key = $map[$key] ?? $key;
                    $normalized[$key] = (bool) $v;
                }

                return isset($normalized[$dayOfWeekFull]) && $normalized[$dayOfWeekFull];
        }
    }

    /**
     * Pause subscription
     */
    public function pause(\Carbon\Carbon $startDate, ?\Carbon\Carbon $endDate = null): void
    {
        $this->update([
            'is_paused' => true,
            'pause_start_date' => $startDate->toDateString(),
            'pause_end_date' => $endDate?->toDateString(),
        ]);
    }

    /**
     * Resume subscription
     */
    public function resume(): void
    {
        $this->update([
            'is_paused' => false,
            'pause_start_date' => null,
            'pause_end_date' => null,
        ]);
    }

    /**
     * Add excluded date
     */
    public function addExcludedDate(\Carbon\Carbon $date): void
    {
        $excludedDates = $this->excluded_dates ?? [];
        $dateString = $date->toDateString();

        if (! in_array($dateString, $excludedDates)) {
            $excludedDates[] = $dateString;
            $this->update(['excluded_dates' => $excludedDates]);
        }
    }

    /**
     * Log subscription activity
     */
    public function logActivity(string $action, ?array $oldValues = null, ?array $newValues = null, ?array $changes = null, ?string $reason = null, ?string $notes = null): void
    {
        $this->logs()->create([
            'action' => $action,
            'old_values' => $oldValues,
            'new_values' => $newValues,
            'changes' => $changes,
            'reason' => $reason,
            'user_id' => Auth::id(),
            'ip_address' => Request::ip(),
            'notes' => $notes,
        ]);
    }

    /**
     * Log subscription creation
     */
    public function logCreation(): void
    {
        $this->logActivity('created', null, $this->toArray(), null, 'Subscription created');
    }

    /**
     * Log subscription update with changes
     */
    public function logUpdate(array $originalData, array $changes): void
    {
        $this->logActivity('updated', $originalData, $this->toArray(), $changes, 'Subscription updated');
    }

    /**
     * Log subscription pause
     */
    public function logPause(string $startDate, ?string $endDate = null, ?string $reason = null): void
    {
        $this->logActivity('paused', null, [
            'pause_start_date' => $startDate,
            'pause_end_date' => $endDate,
        ], null, $reason, $endDate ? "Paused from {$startDate} to {$endDate}" : "Paused indefinitely from {$startDate}");
    }

    /**
     * Log subscription resume
     */
    public function logResume(?string $reason = null): void
    {
        $this->logActivity('resumed', null, null, null, $reason, 'Subscription resumed');
    }

    /**
     * Log subscription cancellation
     */
    public function logCancellation(?string $reason = null): void
    {
        $this->logActivity('cancelled', null, null, null, $reason, 'Subscription cancelled');
    }

    /**
     * Get expected content amount per delivery
     *
     * @return float Total content per delivery (e.g., 2 packages of 1L = 2.0 liters)
     */
    public function getExpectedContentPerDelivery(): float
    {
        return $this->package_quantity * $this->productVariant->content_quantity;
    }

    /**
     * Get subscription display summary
     *
     * @return string Formatted subscription summary
     */
    public function getSubscriptionSummary(): string
    {
        $contentPerDelivery = $this->getExpectedContentPerDelivery();
        $contentUnit = $this->productVariant->getContentUnitShort();

        return "{$this->package_quantity} packages ({$contentPerDelivery}{$contentUnit}) per delivery";
    }

    /**
     * Log quantity change
     */
    public function logQuantityChange(int $oldQuantity, int $newQuantity, ?string $reason = null): void
    {
        $this->logActivity('quantity_changed', null, null, [
            'package_quantity' => [
                'old' => $oldQuantity,
                'new' => $newQuantity,
            ],
        ], $reason, "Package quantity changed from {$oldQuantity} to {$newQuantity}");
    }

    /**
     * Log product addition
     */
    public function logProductAddition(string $productName, ?string $reason = null): void
    {
        $this->logActivity('product_added', null, null, null, $reason, "Product added: {$productName}");
    }

    /**
     * Log product removal
     */
    public function logProductRemoval(string $productName, ?string $reason = null): void
    {
        $this->logActivity('product_removed', null, null, null, $reason, "Product removed: {$productName}");
    }
}
