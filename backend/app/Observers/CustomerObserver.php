<?php

declare(strict_types=1);

namespace App\Observers;

use App\Models\Customer;
use App\Models\CustomerHistory;
use Illuminate\Support\Facades\Auth;

class CustomerObserver
{
    /**
     * Handle the Customer "created" event.
     */
    public function created(Customer $customer): void
    {
        $this->logChange($customer, 'created', null, $customer->getAttributes());
    }

    /**
     * Handle the Customer "updated" event.
     */
    public function updated(Customer $customer): void
    {
        // Get the original (old) values and new values
        $oldValues = $customer->getOriginal();
        $newValues = $customer->getAttributes();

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
        if (! empty($changedFields)) {
            $action = 'updated';

            // Special case: if only is_active changed, mark as status_changed
            if (count($changedFields) === 1 && in_array('is_active', $changedFields)) {
                $action = 'status_changed';
            }

            $this->logChange($customer, $action, $oldData, $newData, $changedFields);
        }
    }

    /**
     * Handle the Customer "deleted" event.
     */
    public function deleted(Customer $customer): void
    {
        $this->logChange($customer, 'deleted', $customer->getAttributes(), null);
    }

    /**
     * Handle the Customer "restored" event.
     */
    public function restored(Customer $customer): void
    {
        $this->logChange($customer, 'restored', null, $customer->getAttributes());
    }

    /**
     * Log the change to customer_history table
     */
    private function logChange(
        Customer $customer,
        string $action,
        ?array $oldValues,
        ?array $newValues,
        ?array $changedFields = null
    ): void {
        // Get current user
        $user = Auth::user();

        // Get request data for IP and user agent
        $request = request();

        // Normalize date/datetime fields for consistent formatting
        $dateFields = ['join_date'];

        if ($oldValues) {
            foreach ($dateFields as $field) {
                if (isset($oldValues[$field]) && $oldValues[$field]) {
                    // Convert to Y-m-d format (cast to string: the attribute may
                    // already be a Carbon instance, which strtotime rejects)
                    $oldValues[$field] = date('Y-m-d', strtotime((string) $oldValues[$field]));
                }
            }
        }

        if ($newValues) {
            foreach ($dateFields as $field) {
                if (isset($newValues[$field]) && $newValues[$field]) {
                    // Convert to Y-m-d format (cast to string: the attribute may
                    // already be a Carbon instance, which strtotime rejects)
                    $newValues[$field] = date('Y-m-d', strtotime((string) $newValues[$field]));
                }
            }
        }

        CustomerHistory::create([
            'customer_id' => $customer->id,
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
