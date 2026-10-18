<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class SubscriptionLog extends Model
{
    use HasUuids;

    protected $fillable = [
        'branch_id',
        'subscription_id',
        'action',
        'old_values',
        'new_values',
        'changes',
        'reason',
        'user_id',
        'ip_address',
        'notes',
    ];

    protected $casts = [
        'old_values' => 'array',
        'new_values' => 'array',
        'changes' => 'array',
        'created_at' => 'datetime',
        'updated_at' => 'datetime',
    ];

    /**
     * Get the branch this log belongs to
     */
    public function branch(): BelongsTo
    {
        return $this->belongsTo(Branch::class);
    }

    /**
     * Get the subscription this log belongs to
     */
    public function subscription(): BelongsTo
    {
        return $this->belongsTo(Subscription::class);
    }

    /**
     * Get the user who made the change
     */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /**
     * Get formatted action description
     */
    public function getFormattedActionAttribute(): string
    {
        return match ($this->action) {
            'created' => 'Subscription Created',
            'updated' => 'Subscription Updated',
            'paused' => 'Subscription Paused',
            'resumed' => 'Subscription Resumed',
            'cancelled' => 'Subscription Cancelled',
            'auto_renewed' => 'Subscription Auto-Renewed',
            'quantity_changed' => 'Quantity Changed',
            'product_added' => 'Product Added',
            'product_removed' => 'Product Removed',
            'schedule_changed' => 'Schedule Changed',
            'billing_changed' => 'Billing Type Changed',
            default => ucfirst(str_replace('_', ' ', $this->action))
        };
    }

    /**
     * Get human-readable change description
     */
    public function getChangeDescriptionAttribute(): string
    {
        if (! $this->changes) {
            return $this->formatted_action;
        }

        $descriptions = [];

        foreach ($this->changes as $field => $change) {
            switch ($field) {
                case 'quantity':
                    $descriptions[] = "Quantity changed from {$change['old']} to {$change['new']}";
                    break;
                case 'delivery_schedule_type':
                    $descriptions[] = "Schedule changed from {$change['old']} to {$change['new']}";
                    break;
                case 'billing_type':
                    $descriptions[] = "Billing type changed from {$change['old']} to {$change['new']}";
                    break;
                case 'delivery_slot':
                    $descriptions[] = "Delivery slot changed from {$change['old']} to {$change['new']}";
                    break;
                case 'start_date':
                    $descriptions[] = "Start date changed from {$change['old']} to {$change['new']}";
                    break;
                case 'end_date':
                    $descriptions[] = "End date changed from {$change['old']} to {$change['new']}";
                    break;
                default:
                    $descriptions[] = ucfirst(str_replace('_', ' ', $field))." changed from {$change['old']} to {$change['new']}";
            }
        }

        return implode(', ', $descriptions);
    }
}
