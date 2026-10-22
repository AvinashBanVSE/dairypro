<?php

declare(strict_types=1);

namespace App\Services\Accounting;

use App\Models\Supplier;
use App\Models\SupplierLedger;
use App\Models\SupplierPayment;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;

class SupplierLedgerService
{
    /**
     * Get current balance for supplier (from cached column)
     */
    public function getCurrentBalance(string $supplierId): float
    {
        $supplier = Supplier::find($supplierId);

        return $supplier ? (float) $supplier->current_balance : 0.00;
    }

    /**
     * Record purchase in supplier ledger
     */
    public function recordPurchase(
        string $supplierId,
        string $referenceId,
        float $amount,
        Carbon $date,
        string $userId,
        string $referenceType = 'goods_receipt'
    ): void {
        DB::transaction(function () use ($supplierId, $referenceId, $amount, $date, $userId, $referenceType) {
            // Lock supplier row to prevent race conditions
            $supplier = Supplier::where('id', $supplierId)
                ->lockForUpdate()
                ->first();

            if (! $supplier) {
                throw new \Exception("Supplier not found: {$supplierId}");
            }

            $currentBalance = (float) $supplier->current_balance;
            $newBalance = $currentBalance + $amount; // Purchase increases amount owed to supplier

            // Update supplier balance
            $supplier->update(['current_balance' => $newBalance]);

            // Create ledger entry
            SupplierLedger::create([
                'branch_id' => $supplier->branch_id,
                'supplier_id' => $supplierId,
                'transaction_date' => $date->toDateString(),
                'transaction_type' => 'purchase',
                'reference_type' => $referenceType,
                'reference_id' => $referenceId,
                'description' => 'Purchase recorded',
                'debit_amount' => $amount,
                'credit_amount' => 0,
                'balance' => $newBalance,
                'created_by' => $userId,
            ]);
        });
    }

    /**
     * Record payment to supplier
     */
    public function recordPayment(
        string $supplierId,
        string $paymentId,
        float $amount,
        Carbon $date,
        string $userId
    ): void {
        DB::transaction(function () use ($supplierId, $paymentId, $amount, $date, $userId) {
            // Lock supplier row to prevent race conditions
            $supplier = Supplier::where('id', $supplierId)
                ->lockForUpdate()
                ->first();

            if (! $supplier) {
                throw new \Exception("Supplier not found: {$supplierId}");
            }

            $currentBalance = (float) $supplier->current_balance;
            $newBalance = $currentBalance - $amount; // Payment reduces amount owed to supplier

            // Update supplier balance
            $supplier->update(['current_balance' => $newBalance]);

            // Create ledger entry
            SupplierLedger::create([
                'branch_id' => $supplier->branch_id,
                'supplier_id' => $supplierId,
                'transaction_date' => $date->toDateString(),
                'transaction_type' => 'payment',
                'reference_type' => 'payment',
                'reference_id' => $paymentId,
                'description' => 'Payment made to supplier',
                'debit_amount' => 0,
                'credit_amount' => $amount,
                'balance' => $newBalance,
                'created_by' => $userId,
            ]);
        });
    }

    /**
     * Record a supplier payment (creates the payment row + ledger entry).
     */
    public function recordSupplierPayment(array $data): SupplierPayment
    {
        return DB::transaction(function () use ($data) {
            $supplier = Supplier::find($data['supplier_id']);
            if (! $supplier) {
                throw new \Exception("Supplier not found: {$data['supplier_id']}");
            }

            $paymentNumber = $this->generatePaymentNumber($data['branch_id']);

            $payment = SupplierPayment::create([
                'business_id' => $supplier->business_id,
                'branch_id' => $data['branch_id'],
                'supplier_id' => $supplier->id,
                'payment_number' => $paymentNumber,
                'payment_date' => $data['payment_date'],
                'amount' => $data['amount'],
                'payment_method' => $data['payment_method'],
                'reference_number' => $data['reference_number'] ?? null,
                'notes' => $data['notes'] ?? null,
                'recorded_by' => $data['paid_by'],
            ]);

            $this->recordPayment(
                $supplier->id,
                $payment->id,
                (float) $data['amount'],
                Carbon::parse($data['payment_date']),
                $data['paid_by']
            );

            return $payment;
        });
    }

    /**
     * Get supplier payment statistics for a branch.
     */
    public function getPaymentStats(string $branchId, ?Carbon $fromDate = null, ?Carbon $toDate = null): array
    {
        $query = SupplierPayment::where('branch_id', $branchId);

        if ($fromDate) {
            $query->where('payment_date', '>=', $fromDate->toDateString());
        }

        if ($toDate) {
            $query->where('payment_date', '<=', $toDate->toDateString());
        }

        $payments = $query->get();

        return [
            'total_payments' => $payments->count(),
            'total_amount' => (float) $payments->sum('amount'),
            'avg_payment_amount' => $payments->avg('amount') !== null ? (float) $payments->avg('amount') : 0.0,
            'by_method' => $payments->groupBy('payment_method')->map(fn ($group) => [
                'count' => $group->count(),
                'amount' => (float) $group->sum('amount'),
            ]),
        ];
    }

    /**
     * Reverse a supplier payment (delete payment + ledger entry, restore balance).
     */
    public function reverseSupplierPayment(SupplierPayment $payment): void
    {
        DB::transaction(function () use ($payment) {
            $supplier = Supplier::find($payment->supplier_id);
            if (! $supplier) {
                throw new \Exception("Supplier not found: {$payment->supplier_id}");
            }

            // Remove the matching ledger entry
            SupplierLedger::where('reference_type', 'payment')
                ->where('reference_id', $payment->id)
                ->delete();

            // Restore supplier balance (payment had reduced it)
            $restoredBalance = (float) $supplier->current_balance + (float) $payment->amount;
            $supplier->update(['current_balance' => $restoredBalance]);

            $payment->delete();
        });
    }

    /**
     * Generate a unique payment number for a branch.
     */
    private function generatePaymentNumber(string $branchId): string
    {
        $prefix = 'PAY-'.now()->format('Ymd').'-';

        $lastPayment = SupplierPayment::where('payment_number', 'LIKE', $prefix.'%')
            ->where('branch_id', $branchId)
            ->orderBy('payment_number', 'desc')
            ->first();

        $nextNumber = 1;
        if ($lastPayment && str_starts_with($lastPayment->payment_number, $prefix)) {
            $lastNumber = (int) substr($lastPayment->payment_number, strlen($prefix));
            $nextNumber = $lastNumber + 1;
        }

        return $prefix.str_pad((string) $nextNumber, 4, '0', STR_PAD_LEFT);
    }

    /**
     * Record advance payment to supplier
     */
    public function recordAdvancePayment(
        string $supplierId,
        string $paymentId,
        float $amount,
        Carbon $date,
        string $userId
    ): void {
        DB::transaction(function () use ($supplierId, $paymentId, $amount, $date, $userId) {
            $supplier = Supplier::find($supplierId);
            if (! $supplier) {
                throw new \Exception("Supplier not found: {$supplierId}");
            }

            $currentBalance = $this->getCurrentBalance($supplierId);
            $newBalance = $currentBalance - $amount; // Advance payment reduces outstanding (credit)

            // Update supplier balance
            $supplier->update(['current_balance' => $newBalance]);

            // Create ledger entry
            SupplierLedger::create([
                'branch_id' => $supplier->branch_id,
                'supplier_id' => $supplierId,
                'transaction_date' => $date->toDateString(),
                'transaction_type' => 'advance',
                'reference_type' => 'payment',
                'reference_id' => $paymentId,
                'description' => 'Advance payment made to supplier',
                'debit_amount' => 0,
                'credit_amount' => $amount,
                'balance' => $newBalance,
                'created_by' => $userId,
            ]);
        });
    }

    /**
     * Record credit note
     */
    public function recordCreditNote(
        string $supplierId,
        string $noteId,
        float $amount,
        string $reason,
        Carbon $date,
        string $userId
    ): void {
        DB::transaction(function () use ($supplierId, $noteId, $amount, $reason, $date, $userId) {
            $supplier = Supplier::find($supplierId);
            if (! $supplier) {
                throw new \Exception("Supplier not found: {$supplierId}");
            }

            $currentBalance = $this->getCurrentBalance($supplierId);
            $newBalance = $currentBalance - $amount; // Credit note reduces amount owed

            // Create ledger entry
            SupplierLedger::create([
                'branch_id' => $supplier->branch_id,
                'supplier_id' => $supplierId,
                'transaction_date' => $date->toDateString(),
                'transaction_type' => 'credit_note',
                'reference_type' => 'adjustment_note',
                'reference_id' => $noteId,
                'description' => 'Credit note: '.$reason,
                'debit_amount' => 0,
                'credit_amount' => $amount,
                'balance' => $newBalance,
                'created_by' => $userId,
            ]);

            // Update supplier balance
            $supplier->update(['current_balance' => $newBalance]);
        });
    }

    /**
     * Record debit note
     */
    public function recordDebitNote(
        string $supplierId,
        string $noteId,
        float $amount,
        string $reason,
        Carbon $date,
        string $userId
    ): void {
        DB::transaction(function () use ($supplierId, $noteId, $amount, $reason, $date, $userId) {
            $supplier = Supplier::find($supplierId);
            if (! $supplier) {
                throw new \Exception("Supplier not found: {$supplierId}");
            }

            $currentBalance = $this->getCurrentBalance($supplierId);
            $newBalance = $currentBalance + $amount; // Debit note increases amount owed

            // Create ledger entry
            SupplierLedger::create([
                'branch_id' => $supplier->branch_id,
                'supplier_id' => $supplierId,
                'transaction_date' => $date->toDateString(),
                'transaction_type' => 'debit_note',
                'reference_type' => 'adjustment_note',
                'reference_id' => $noteId,
                'description' => 'Debit note: '.$reason,
                'debit_amount' => $amount,
                'credit_amount' => 0,
                'balance' => $newBalance,
                'created_by' => $userId,
            ]);

            // Update supplier balance
            $supplier->update(['current_balance' => $newBalance]);
        });
    }

    /**
     * Get ledger statement for supplier
     */
    public function getLedgerStatement(
        string $supplierId,
        ?Carbon $fromDate = null,
        ?Carbon $toDate = null
    ): array {
        $supplier = Supplier::find($supplierId);
        if (! $supplier) {
            throw new \Exception("Supplier not found: {$supplierId}");
        }

        // Get opening balance (balance before the from_date)
        $openingBalance = 0;
        if ($fromDate) {
            $lastEntry = SupplierLedger::where('supplier_id', $supplierId)
                ->where('transaction_date', '<', $fromDate->toDateString())
                ->orderBy('transaction_date', 'desc')
                ->orderBy('created_at', 'desc')
                ->first();
            $openingBalance = $lastEntry ? (float) $lastEntry->balance : 0;
        }

        $query = SupplierLedger::query()
            ->where('supplier_id', $supplierId)
            ->orderBy('transaction_date', 'asc')
            ->orderBy('created_at', 'asc');

        if ($fromDate) {
            $query->where('transaction_date', '>=', $fromDate->toDateString());
        }

        if ($toDate) {
            $query->where('transaction_date', '<=', $toDate->toDateString());
        }

        $entries = $query->get();

        return [
            'supplier' => [
                'id' => $supplier->id,
                'name' => $supplier->name,
                'supplier_code' => $supplier->supplier_code,
                'current_balance' => (float) $supplier->current_balance,
            ],
            'opening_balance' => $openingBalance,
            'entries' => $entries->map(function ($entry) {
                return [
                    'id' => $entry->id,
                    'date' => $entry->transaction_date,
                    'transaction_type' => $entry->transaction_type,
                    'reference_type' => $entry->reference_type,
                    'reference_id' => $entry->reference_id,
                    'reference_number' => $entry->reference_type.'-'.substr($entry->reference_id, 0, 8),
                    'debit_amount' => (float) $entry->debit_amount,
                    'credit_amount' => (float) $entry->credit_amount,
                    'balance' => (float) $entry->balance,
                    'description' => $entry->description,
                ];
            })->toArray(),
            'closing_balance' => $entries->last() ? (float) $entries->last()->balance : $openingBalance,
            'total_debits' => (float) $entries->sum('debit_amount'),
            'total_credits' => (float) $entries->sum('credit_amount'),
        ];
    }

    /**
     * Get suppliers with outstanding balances
     */
    public function getSuppliersWithOutstandingBalances(): array
    {
        $suppliers = Supplier::query()
            ->where('is_active', true)
            ->get();

        $outstanding = [];

        foreach ($suppliers as $supplier) {
            $balance = $this->getCurrentBalance($supplier->id);
            if ($balance > 0) {
                $outstanding[] = [
                    'supplier_id' => $supplier->id,
                    'supplier_name' => $supplier->name,
                    'supplier_code' => $supplier->supplier_code,
                    'phone' => $supplier->phone,
                    'outstanding_balance' => $balance,
                ];
            }
        }

        return $outstanding;
    }

    /**
     * Recalculate supplier balance from ledger
     */
    public function recalculateSupplierBalance(string $supplierId): float
    {
        $supplier = Supplier::find($supplierId);
        if (! $supplier) {
            throw new \Exception("Supplier not found: {$supplierId}");
        }

        $debits = SupplierLedger::where('supplier_id', $supplierId)->sum('debit_amount');
        $credits = SupplierLedger::where('supplier_id', $supplierId)->sum('credit_amount');
        $newBalance = $debits - $credits;

        $supplier->update(['current_balance' => $newBalance]);

        return $newBalance;
    }

    /**
     * Get purchase summary for supplier
     */
    public function getPurchaseSummary(
        string $supplierId,
        ?Carbon $fromDate = null,
        ?Carbon $toDate = null
    ): array {
        $query = SupplierLedger::where('supplier_id', $supplierId)
            ->where('transaction_type', 'purchase');

        if ($fromDate) {
            $query->where('transaction_date', '>=', $fromDate->toDateString());
        }

        if ($toDate) {
            $query->where('transaction_date', '<=', $toDate->toDateString());
        }

        $purchases = $query->get();

        return [
            'total_purchases' => $purchases->count(),
            'total_amount' => $purchases->sum('debit_amount'),
            'avg_purchase_amount' => $purchases->avg('debit_amount'),
            'purchases_by_month' => $purchases->groupBy(function ($item) {
                return Carbon::parse($item->transaction_date)->format('Y-m');
            })->map(function ($group) {
                return [
                    'count' => $group->count(),
                    'amount' => $group->sum('debit_amount'),
                ];
            }),
        ];
    }
}
