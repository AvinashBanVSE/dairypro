<?php

namespace App\Services\Accounting;

use App\Models\CustomerLedger;
use App\Models\Customer;
use App\Models\Delivery;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;

/**
 * LedgerService - Customer financial ledger management
 * 
 * Core accounting service maintaining customer account balances and transaction history.
 * Implements double-entry accounting principles with debits/credits.
 * 
 * Ledger Principles:
 * - Debit (Dr): Increases amount owed BY customer (deliveries, sales)
 * - Credit (Cr): Decreases amount owed/increases prepaid (payments, advances)
 * - Balance: Positive = customer owes business, Negative = business owes customer (prepaid)
 * 
 * Transaction Types:
 * - delivery: Postpaid delivery (debit) or prepaid consumption (debit towards zero)
 * - payment: Customer payment reducing outstanding (credit)
 * - prepaid_advance: Customer advance payment creating negative balance (credit)
 * - counter_sale: POS sale using prepaid balance or creating debt
 * - adjustment: Manual corrections (credit notes, debit notes)
 * 
 * Key Features:
 * - Transaction-safe with row locking to prevent race conditions
 * - Cached balance in customer.current_balance for performance
 * - Complete audit trail in customer_ledger table
 * - Supports prepaid, postpaid, and pay-per-parcel billing
 * 
 * Balance Interpretation:
 * - balance > 0: Customer has outstanding debt to business
 * - balance = 0: Account settled
 * - balance < 0: Customer has prepaid credit/wallet balance
 * 
 * Usage Pattern:
 * 1. Lock customer record (lockForUpdate)
 * 2. Calculate new balance
 * 3. Create ledger entry with before/after balance
 * 4. Update customer.current_balance
 * 5. Transaction commit
 * 
 * @package App\Services\Accounting
 * @see App\Models\CustomerLedger
 * @see App\Models\Customer
 */
class LedgerService
{
    /**
     * Get current balance for customer (from cached column)
     */
    public function getCurrentBalance(string $customerId): float
    {
        $customer = Customer::find($customerId);
        return $customer ? (float) $customer->current_balance : 0.00;
    }

    /**
     * Record a delivery in the ledger using the canonical billing-type rule.
     *
     * Single source of truth for "which deliveries create a ledger entry":
     * - prepaid / postpaid: always recorded (prepaid consumes the wallet,
     *   postpaid adds to the amount owed)
     * - pay_per_parcel: no ledger entry (already paid at delivery)
     * - manual deliveries without a subscription: no ledger entry
     *
     * Both the dashboard path (DeliveryController) and the mobile path
     * (MobileController) call this, so the rule cannot drift (audit N1).
     */
    public function recordDeliveryFor(Delivery $delivery, Carbon $date): void
    {
        $billingType = $delivery->subscription?->billing_type;

        if (!in_array($billingType, ['prepaid', 'postpaid'], true)) {
            return;
        }

        $this->recordDelivery(
            $delivery->customer_id,
            $delivery->id,
            $delivery->getActualDeliveredAmount(),
            $billingType,
            $date
        );
    }

    /**
     * Record delivery in ledger (postpaid or prepaid deduction)
     */
    public function recordDelivery(
        string $customerId,
        string $deliveryId,
        float $amount,
        string $billingType,
        Carbon $date
    ): void {
        DB::transaction(function () use ($customerId, $deliveryId, $amount, $billingType, $date) {
            // Idempotency: skip if already recorded for this delivery
            if (CustomerLedger::where('reference_type', 'delivery')
                ->where('reference_id', $deliveryId)
                ->exists()) {
                return;
            }
            // Lock customer row to prevent race conditions
            $customer = Customer::where('id', $customerId)
                ->lockForUpdate()
                ->first();

            if (!$customer) {
                throw new \Exception("Customer not found: {$customerId}");
            }

            $currentBalance = (float) $customer->current_balance;

            if ($billingType === 'prepaid') {
                // Prepaid delivery CONSUMES previously credited advance
                // Increase outstanding (debit) towards zero
                $newBalance = $currentBalance + $amount;

                // Update customer balance
                $customer->update(['current_balance' => $newBalance]);

                // Create ledger entry
                CustomerLedger::create([
                    'branch_id' => $customer->branch_id,
                    'customer_id' => $customerId,
                    'transaction_date' => $date->toDateString(),
                    'transaction_type' => 'delivery',
                    'reference_type' => 'delivery',
                    'reference_id' => $deliveryId,
                    'description' => "Prepaid delivery consumed",
                    'debit_amount' => $amount,
                    'credit_amount' => 0,
                    'balance' => $newBalance,
                ]);

            } elseif ($billingType === 'postpaid') {
                // Add to amount due (debit increases balance owed)
                $newBalance = $currentBalance + $amount;
                
                // Update customer balance
                $customer->update(['current_balance' => $newBalance]);

                // Create ledger entry
                CustomerLedger::create([
                    'branch_id' => $customer->branch_id,
                    'customer_id' => $customerId,
                    'transaction_date' => $date->toDateString(),
                    'transaction_type' => 'delivery',
                    'reference_type' => 'delivery',
                    'reference_id' => $deliveryId,
                    'description' => "Delivery to be paid",
                    'debit_amount' => $amount,
                    'credit_amount' => 0,
                    'balance' => $newBalance,
                ]);
            }
            // pay_per_parcel: No ledger entry (paid upfront)
        });
    }

    /**
     * Record payment
     */
    public function recordPayment(
        string $customerId,
        string $paymentId,
        float $amount,
        Carbon $date
    ): void {
        DB::transaction(function () use ($customerId, $paymentId, $amount, $date) {
            // Idempotency guard: skip if this payment has already been recorded in the ledger
            if (CustomerLedger::where('reference_type', 'payment')
                ->where('reference_id', $paymentId)
                ->exists()) {
                return; // Already recorded; do not apply again
            }

            // Lock customer row to prevent race conditions
            $customer = Customer::where('id', $customerId)
                ->lockForUpdate()
                ->first();

            if (!$customer) {
                throw new \Exception("Customer not found: {$customerId}");
            }

            $currentBalance = (float) $customer->current_balance;
            $newBalance = $currentBalance - $amount; // Payment reduces amount owed

            // Update customer balance
            $customer->update(['current_balance' => $newBalance]);

            // Create ledger entry
            CustomerLedger::create([
                'branch_id' => $customer->branch_id,
                'customer_id' => $customerId,
                'transaction_date' => $date->toDateString(),
                'transaction_type' => 'payment',
                'reference_type' => 'payment',
                'reference_id' => $paymentId,
                'description' => "Payment received",
                'debit_amount' => 0,
                'credit_amount' => $amount,
                'balance' => $newBalance,
            ]);
        });
    }

    /**
     * Record prepaid advance
     */
    public function recordPrepaidAdvance(
        string $customerId,
        string $paymentId,
        float $amount,
        Carbon $date
    ): void {
        DB::transaction(function () use ($customerId, $paymentId, $amount, $date) {
            // Idempotency: skip if already recorded
            if (CustomerLedger::where('reference_type', 'payment')
                ->where('reference_id', $paymentId)
                ->exists()) {
                return;
            }

            // Lock customer row
            $customer = Customer::where('id', $customerId)
                ->lockForUpdate()
                ->first();
            if (!$customer) {
                throw new \Exception("Customer not found: {$customerId}");
            }

            $currentBalance = (float) $customer->current_balance;
            $newBalance = $currentBalance - $amount; // Credit reduces outstanding

            $customer->update(['current_balance' => $newBalance]);

            CustomerLedger::create([
                'branch_id' => $customer->branch_id,
                'customer_id' => $customerId,
                'transaction_date' => $date->toDateString(),
                'transaction_type' => 'prepaid_advance',
                'reference_type' => 'payment',
                'reference_id' => $paymentId,
                'description' => 'Prepaid advance received',
                'debit_amount' => 0,
                'credit_amount' => $amount,
                'balance' => $newBalance,
            ]);
        });
    }

    /**
     * Record counter sale using prepaid balance (wallet consumption)
     */
    public function recordCounterSalePrepaid(
        string $customerId,
        string $saleId,
        float $amount,
        Carbon $date
    ): void {
        DB::transaction(function () use ($customerId, $saleId, $amount, $date) {
            // Idempotency: skip if already recorded
            if (CustomerLedger::where('reference_type', 'counter_sale')
                ->where('reference_id', $saleId)
                ->exists()) {
                return;
            }

            // Lock customer row
            $customer = Customer::where('id', $customerId)
                ->lockForUpdate()
                ->first();
            if (!$customer) {
                throw new \Exception("Customer not found: {$customerId}");
            }

            $currentBalance = (float) $customer->current_balance;
            $newBalance = $currentBalance + $amount; // Consume prepaid towards zero

            if ($currentBalance >= 0 || $newBalance > 0) {
                throw new \Exception('Insufficient prepaid balance');
            }

            $customer->update(['current_balance' => $newBalance]);

            CustomerLedger::create([
                'branch_id' => $customer->branch_id,
                'customer_id' => $customerId,
                'transaction_date' => $date->toDateString(),
                'transaction_type' => 'counter_sale',
                'reference_type' => 'counter_sale',
                'reference_id' => $saleId,
                'description' => 'Counter sale (prepaid consumption)',
                'debit_amount' => $amount,
                'credit_amount' => 0,
                'balance' => $newBalance,
            ]);
        });
    }

    /**
     * Record counter sale in ledger
     */
    public function recordCounterSale(
        string $customerId,
        string $saleId,
        float $amount,
        Carbon $date
    ): void {
        DB::transaction(function () use ($customerId, $saleId, $amount, $date) {
            // Idempotency: skip if already recorded
            if (CustomerLedger::where('reference_type', 'counter_sale')
                ->where('reference_id', $saleId)
                ->exists()) {
                return;
            }

            // Lock customer row
            $customer = Customer::where('id', $customerId)
                ->lockForUpdate()
                ->first();
            if (!$customer) {
                throw new \Exception("Customer not found: {$customerId}");
            }

            $currentBalance = (float) $customer->current_balance;
            $newBalance = $currentBalance + $amount; // Sale increases amount owed

            $customer->update(['current_balance' => $newBalance]);

            CustomerLedger::create([
                'branch_id' => $customer->branch_id,
                'customer_id' => $customerId,
                'transaction_date' => $date->toDateString(),
                'transaction_type' => 'counter_sale',
                'reference_type' => 'counter_sale',
                'reference_id' => $saleId,
                'description' => 'Counter sale',
                'debit_amount' => $amount,
                'credit_amount' => 0,
                'balance' => $newBalance,
            ]);
        });
    }

    /**
     * Record credit note
     */
    public function recordCreditNote(
        string $customerId,
        string $noteId,
        float $amount,
        string $reason,
        Carbon $date
    ): void {
        DB::transaction(function () use ($customerId, $noteId, $amount, $reason, $date) {
            // Idempotency: skip if already recorded
            if (CustomerLedger::where('reference_type', 'adjustment_note')
                ->where('reference_id', $noteId)
                ->exists()) {
                return;
            }

            // Lock customer row
            $customer = Customer::where('id', $customerId)
                ->lockForUpdate()
                ->first();
            if (!$customer) {
                throw new \Exception("Customer not found: {$customerId}");
            }

            $currentBalance = (float) $customer->current_balance;
            $newBalance = $currentBalance - $amount; // Credit note reduces amount owed

            // Update cached customer balance
            $customer->update(['current_balance' => $newBalance]);

            CustomerLedger::create([
                'branch_id' => $customer->branch_id,
                'customer_id' => $customerId,
                'transaction_date' => $date->toDateString(),
                'transaction_type' => 'credit_note',
                'reference_type' => 'adjustment_note',
                'reference_id' => $noteId,
                'description' => 'Credit note: ' . $reason,
                'debit_amount' => 0,
                'credit_amount' => $amount,
                'balance' => $newBalance,
            ]);
        });
    }

    /**
     * Record debit note
     */
    public function recordDebitNote(
        string $customerId,
        string $noteId,
        float $amount,
        string $reason,
        Carbon $date
    ): void {
        DB::transaction(function () use ($customerId, $noteId, $amount, $reason, $date) {
            // Idempotency: skip if already recorded
            if (CustomerLedger::where('reference_type', 'adjustment_note')
                ->where('reference_id', $noteId)
                ->exists()) {
                return;
            }

            // Lock customer row
            $customer = Customer::where('id', $customerId)
                ->lockForUpdate()
                ->first();
            if (!$customer) {
                throw new \Exception("Customer not found: {$customerId}");
            }

            $currentBalance = (float) $customer->current_balance;
            $newBalance = $currentBalance + $amount; // Debit note increases amount owed

            // Update cached customer balance
            $customer->update(['current_balance' => $newBalance]);

            CustomerLedger::create([
                'branch_id' => $customer->branch_id,
                'customer_id' => $customerId,
                'transaction_date' => $date->toDateString(),
                'transaction_type' => 'debit_note',
                'reference_type' => 'adjustment_note',
                'reference_id' => $noteId,
                'description' => 'Debit note: ' . $reason,
                'debit_amount' => $amount,
                'credit_amount' => 0,
                'balance' => $newBalance,
            ]);
        });
    }

    /**
     * Get ledger statement for customer
     */
    public function getLedgerStatement(
        string $customerId,
        Carbon $fromDate = null,
        Carbon $toDate = null
    ): array {
        $query = CustomerLedger::query()
            ->where('customer_id', $customerId)
            ->orderBy('transaction_date', 'asc')
            ->orderBy('created_at', 'asc')
            ->orderBy('id', 'asc');

        if ($fromDate) {
            $query->where('transaction_date', '>=', $fromDate->toDateString());
        }

        if ($toDate) {
            $query->where('transaction_date', '<=', $toDate->toDateString());
        }

        $entries = $query->get();

        return [
            'customer_id' => $customerId,
            'from_date' => $fromDate?->toDateString(),
            'to_date' => $toDate?->toDateString(),
            'current_balance' => $this->getCurrentBalance($customerId),
            'entries' => $entries->toArray(),
            'summary' => [
                'total_debits' => $entries->sum('debit_amount'),
                'total_credits' => $entries->sum('credit_amount'),
                'net_amount' => $entries->sum('debit_amount') - $entries->sum('credit_amount'),
            ]
        ];
    }

    /**
     * Get customers with outstanding balances
     */
    public function getCustomersWithOutstandingBalances(): array
    {
        $customers = Customer::query()
            ->where('is_active', true)
            ->get();

        $outstanding = [];

        foreach ($customers as $customer) {
            $balance = $this->getCurrentBalance($customer->id);
            if ($balance > 0) {
                $outstanding[] = [
                    'customer_id' => $customer->id,
                    'customer_name' => $customer->name,
                    'customer_code' => $customer->customer_code,
                    'phone' => $customer->phone,
                    'outstanding_balance' => $balance,
                ];
            }
        }

        return $outstanding;
    }
}
