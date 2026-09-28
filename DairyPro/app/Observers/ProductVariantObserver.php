<?php

namespace App\Observers;

use App\Models\ProductVariant;
use App\Models\ProductVariantHistory;
use Illuminate\Support\Facades\Auth;

class ProductVariantObserver
{
    /**
     * Handle the ProductVariant "created" event.
     */
    public function created(ProductVariant $productVariant): void
    {
        $this->logChange($productVariant, 'created', null, $productVariant->getAttributes());
    }

    /**
     * Handle the ProductVariant "updated" event.
     */
    public function updated(ProductVariant $productVariant): void
    {
        // Get the original (old) values and new values
        $oldValues = $productVariant->getOriginal();
        $newValues = $productVariant->getAttributes();

        // Determine which fields actually changed
        $changedFields = [];
        $oldData = [];
        $newData = [];

        foreach ($newValues as $key => $newValue) {
            // Skip timestamps and system fields we don't want to track
            if (in_array($key, ['updated_at', 'created_at'])) {
                continue;
            }

            $oldValue = $oldValues[$key] ?? null;

            // Check if value actually changed
            if ($oldValue != $newValue) {
                $changedFields[] = $key;
                $oldData[$key] = $oldValue;
                $newData[$key] = $newValue;
            }
        }

        // Only log if there are actual changes
        if (!empty($changedFields)) {
            $action = 'updated';
            
            // Special case: if only is_active changed, mark as status_changed
            if (count($changedFields) === 1 && in_array('is_active', $changedFields)) {
                $action = 'status_changed';
            }

            $this->logChange($productVariant, $action, $oldData, $newData, $changedFields);
        }
    }

    /**
     * Handle the ProductVariant "deleted" event.
     */
    public function deleted(ProductVariant $productVariant): void
    {
        $this->logChange($productVariant, 'deleted', $productVariant->getAttributes(), null);
    }

    /**
     * Handle the ProductVariant "restored" event.
     */
    public function restored(ProductVariant $productVariant): void
    {
        $this->logChange($productVariant, 'restored', null, $productVariant->getAttributes());
    }

    /**
     * Log the change to product_variant_history table
     */
    private function logChange(
        ProductVariant $productVariant,
        string $action,
        ?array $oldValues,
        ?array $newValues,
        ?array $changedFields = null
    ): void {
        // Get current user
        $user = Auth::user();
        
        // Get request data for IP and user agent
        $request = request();
        
        // Normalize decimal fields for consistent formatting
        $decimalFields = ['content_quantity'];
        
        if ($oldValues) {
            foreach ($decimalFields as $field) {
                if (isset($oldValues[$field]) && $oldValues[$field] !== null) {
                    // Normalize to 3 decimal places
                    $oldValues[$field] = number_format((float)$oldValues[$field], 3, '.', '');
                }
            }
        }
        
        if ($newValues) {
            foreach ($decimalFields as $field) {
                if (isset($newValues[$field]) && $newValues[$field] !== null) {
                    // Normalize to 3 decimal places
                    $newValues[$field] = number_format((float)$newValues[$field], 3, '.', '');
                }
            }
        }
        
        ProductVariantHistory::create([
            'product_variant_id' => $productVariant->id,
            'changed_by' => $user?->id,
            'action' => $action,
            'old_values' => $oldValues,
            'new_values' => $newValues,
            'changed_fields' => $changedFields,
            'ip_address' => $request?->ip(),
            'user_agent' => $request?->userAgent(),
        ]);
    }
}
