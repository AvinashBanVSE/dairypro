<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class ProductVariantHistory extends Model
{
    use HasUuids;

    protected $table = 'product_variant_history';

    // Disable updated_at since this is an append-only table
    const UPDATED_AT = null;

    protected $fillable = [
        'product_variant_id',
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
     * Get the product variant this history belongs to
     */
    public function productVariant(): BelongsTo
    {
        return $this->belongsTo(ProductVariant::class);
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
            'created' => 'Product variant created',
            'updated' => 'Product variant information updated',
            'deleted' => 'Product variant deleted',
            'restored' => 'Product variant restored from deleted',
            'status_changed' => 'Product variant status changed',
            'price_changed' => 'Product variant price changed',
            default => 'Product variant modified',
        };
    }

    /**
     * Get formatted changed fields with labels
     */
    public function getFormattedChangesAttribute(): array
    {
        $fieldLabels = [
            'sku' => 'SKU',
            'name' => 'Name',
            'packaging_type' => 'Packaging Type',
            'content_quantity' => 'Content Quantity',
            'content_unit' => 'Content Unit',
            'hsn_code' => 'HSN Code',
            'is_active' => 'Status',
            'subcategory_id' => 'Subcategory',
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

            // Format decimal values
            if (in_array($field, ['content_quantity'])) {
                $oldValue = $oldValue ? number_format((float) $oldValue, 3) : null;
                $newValue = $newValue ? number_format((float) $newValue, 3) : null;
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
