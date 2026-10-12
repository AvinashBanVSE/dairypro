<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class CustomerHistory extends Model
{
    use HasUuids;

    protected $table = 'customer_history';

    // Disable updated_at since this is an append-only table
    const UPDATED_AT = null;

    protected $fillable = [
        'customer_id',
        'changed_by',
        'action',
        'old_values',
        'new_values',
        'changed_fields',
        'ip_address',
        'user_agent',
        'reason',
    ];

    protected $casts = [
        'old_values' => 'array',
        'new_values' => 'array',
        'changed_fields' => 'array',
        'created_at' => 'datetime',
    ];

    /**
     * Get the customer this history belongs to
     */
    public function customer(): BelongsTo
    {
        return $this->belongsTo(Customer::class);
    }

    /**
     * Get the user who made the change
     */
    public function changedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'changed_by');
    }

    /**
     * Get a human-readable description of the change
     */
    public function getDescriptionAttribute(): string
    {
        return match ($this->action) {
            'created' => 'Customer created',
            'updated' => 'Customer information updated',
            'deleted' => 'Customer deleted',
            'restored' => 'Customer restored from deleted',
            'status_changed' => 'Customer status changed',
            default => 'Customer modified',
        };
    }

    /**
     * Get formatted changed fields with labels
     */
    public function getFormattedChangesAttribute(): array
    {
        $fieldLabels = [
            'name' => 'Name',
            'phone' => 'Phone',
            'alternate_phone' => 'Alternate Phone',
            'address' => 'Address',
            'customer_type' => 'Customer Type',
            'is_active' => 'Status',
            'join_date' => 'Join Date',
            'current_balance' => 'Current Balance',
        ];

        $changes = [];
        foreach ($this->changed_fields ?? [] as $field) {
            $label = $fieldLabels[$field] ?? ucwords(str_replace('_', ' ', $field));
            $oldValue = $this->old_values[$field] ?? null;
            $newValue = $this->new_values[$field] ?? null;

            // Format boolean values
            if (is_bool($oldValue) || is_bool($newValue)) {
                $oldValue = $oldValue ? 'Active' : 'Inactive';
                $newValue = $newValue ? 'Active' : 'Inactive';
            }

            $changes[] = [
                'field' => $field,
                'label' => $label,
                'old_value' => $oldValue,
                'new_value' => $newValue,
            ];
        }

        return $changes;
    }
}
