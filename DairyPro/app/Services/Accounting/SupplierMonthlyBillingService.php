<?php

namespace App\Services\Accounting;

use App\Models\Supplier;
use App\Models\SupplierMonthlyStatement;
use App\Models\SupplierMonthlyPayment;
use App\Models\SupplierLedger;
use App\Services\Accounting\SupplierLedgerService;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

class SupplierMonthlyBillingService
{
    public function __construct(
        private SupplierLedgerService $ledgerService
    ) {}

    /**
     * Generate monthly statement for a supplier
     */
    public function generateMonthlyStatement(
        string $supplierId,
        string $month,
        string $userId
    ): SupplierMonthlyStatement {
        $supplier = Supplier::find($supplierId);
        if (!$supplier) {
            throw new \Exception("Supplier not found: {$supplierId}");
        }

        $monthDate = Carbon::parse($month . '-01');
        $startDate = $monthDate->copy()->startOfMonth();
        $endDate = $monthDate->copy()->endOfMonth();

        return DB::transaction(function () use ($supplier, $month, $startDate, $endDate, $userId) {
            // Check if statement already exists
            $existingStatement = SupplierMonthlyStatement::where('supplier_id', $supplier->id)
                ->where('statement_month', $month)
                ->where('branch_id', $supplier->branch_id)
                ->first();

            if ($existingStatement) {
                throw new \Exception("Monthly statement already exists for {$month}");
            }

            // Get opening balance (balance before the month)
            $openingBalance = $this->getOpeningBalance($supplier->id, $startDate);

            // Get transactions for the month
            $transactions = $this->getMonthlyTransactions($supplier->id, $startDate, $endDate);

            // Calculate totals
            $totalPurchases = $transactions->where('transaction_type', 'purchase')->sum('debit_amount');
            $totalPayments = $transactions->where('transaction_type', 'payment')->sum('credit_amount');
            $totalAdjustments = $transactions->whereIn('transaction_type', ['credit_note', 'debit_note', 'advance'])->sum(function ($transaction) {
                return $transaction->transaction_type === 'credit_note' || $transaction->transaction_type === 'advance' 
                    ? $transaction->credit_amount 
                    : $transaction->debit_amount;
            });

            $closingBalance = $openingBalance + $totalPurchases - $totalPayments + $totalAdjustments;

            // Generate statement number
            $statementNumber = $this->generateStatementNumber($supplier->branch_id, $month);

            // Create statement
            $statement = SupplierMonthlyStatement::create([
                'branch_id' => $supplier->branch_id,
                'supplier_id' => $supplier->id,
                'statement_number' => $statementNumber,
                'statement_month' => $month,
                'statement_date' => now()->toDateString(),
                'period_start' => $startDate->toDateString(),
                'period_end' => $endDate->toDateString(),
                'opening_balance' => $openingBalance,
                'total_purchases' => $totalPurchases,
                'total_payments' => $totalPayments,
                'total_adjustments' => $totalAdjustments,
                'closing_balance' => $closingBalance,
                'status' => 'generated',
                'generated_at' => now(),
                'created_by' => $userId,
            ]);

            return $statement;
        });
    }

    /**
     * Generate monthly statements for all suppliers in a branch
     */
    public function generateMonthlyStatementsForBranch(
        string $branchId,
        string $month,
        string $userId
    ): array {
        $suppliers = Supplier::where('branch_id', $branchId)
            ->where('is_active', true)
            ->get();

        $results = [];
        $errors = [];

        foreach ($suppliers as $supplier) {
            try {
                $statement = $this->generateMonthlyStatement($supplier->id, $month, $userId);
                $results[] = [
                    'supplier_id' => $supplier->id,
                    'supplier_name' => $supplier->name,
                    'statement_id' => $statement->id,
                    'statement_number' => $statement->statement_number,
                    'closing_balance' => $statement->closing_balance,
                ];
            } catch (\Exception $e) {
                $errors[] = [
                    'supplier_id' => $supplier->id,
                    'supplier_name' => $supplier->name,
                    'error' => $e->getMessage(),
                ];
            }
        }

        return [
            'generated' => $results,
            'errors' => $errors,
            'total_generated' => count($results),
            'total_errors' => count($errors),
        ];
    }

    /**
     * Record monthly payment for a statement
     */
    public function recordMonthlyPayment(
        string $statementId,
        float $amount,
        string $paymentMethod,
        string $paymentDate,
        string $userId,
        string $referenceNumber = null,
        string $notes = null
    ): SupplierMonthlyPayment {
        $statement = SupplierMonthlyStatement::find($statementId);
        if (!$statement) {
            throw new \Exception("Statement not found: {$statementId}");
        }

        return DB::transaction(function () use ($statement, $amount, $paymentMethod, $paymentDate, $userId, $referenceNumber, $notes) {
            // Generate payment number
            $paymentNumber = $this->generatePaymentNumber($statement->branch_id);

            // Create monthly payment record
            $payment = SupplierMonthlyPayment::create([
                'branch_id' => $statement->branch_id,
                'supplier_id' => $statement->supplier_id,
                'statement_id' => $statement->id,
                'payment_number' => $paymentNumber,
                'payment_date' => $paymentDate,
                'amount' => $amount,
                'payment_method' => $paymentMethod,
                'reference_number' => $referenceNumber,
                'notes' => $notes,
                'recorded_by' => $userId,
            ]);

            // Record in supplier ledger
            $this->ledgerService->recordPayment(
                $statement->supplier_id,
                $payment->id,
                $amount,
                Carbon::parse($paymentDate),
                $userId
            );

            // Update statement totals and status
            $newTotalPayments = $statement->total_payments + $amount;
            $newClosingBalance = $statement->opening_balance + $statement->total_purchases - $newTotalPayments - $statement->total_adjustments;
            
            $statement->update([
                'total_payments' => $newTotalPayments,
                'closing_balance' => $newClosingBalance,
                'status' => $newClosingBalance <= 0 ? 'paid' : 'generated',
                'paid_at' => $newClosingBalance <= 0 ? now() : null,
            ]);

            return $payment;
        });
    }

    /**
     * Get monthly statement details
     */
    public function getMonthlyStatement(string $statementId): array
    {
        $statement = SupplierMonthlyStatement::with(['supplier', 'payments.recordedBy'])
            ->find($statementId);

        if (!$statement) {
            throw new \Exception("Statement not found: {$statementId}");
        }

        // Get detailed transactions for the period (ledger entries)
        $ledgerTransactions = $this->getMonthlyTransactions(
            $statement->supplier_id,
            Carbon::parse($statement->period_start),
            Carbon::parse($statement->period_end)
        );

        // Get payment records for this statement
        $paymentRecords = SupplierMonthlyPayment::where('statement_id', $statementId)
            ->with(['recordedBy'])
            ->orderBy('payment_date', 'asc')
            ->orderBy('created_at', 'asc')
            ->get();

        // Get payment IDs to exclude duplicate ledger entries
        $paymentIds = $paymentRecords->pluck('id')->toArray();

        // Combine ledger transactions and payment records, excluding duplicate payment entries
        $allTransactions = collect();
        
        // Add ledger transactions (excluding payment entries that have corresponding payment records)
        foreach ($ledgerTransactions as $transaction) {
            // Skip ledger entries that correspond to monthly payments
            if ($transaction->transaction_type === 'payment' && 
                in_array($transaction->reference_id, $paymentIds)) {
                continue;
            }
            
            $allTransactions->push([
                'id' => $transaction->id,
                'date' => $transaction->transaction_date,
                'transaction_type' => $transaction->transaction_type,
                'reference_type' => $transaction->reference_type,
                'reference_id' => $transaction->reference_id,
                'reference_number' => $transaction->reference_number,
                'debit_amount' => $transaction->debit_amount,
                'credit_amount' => $transaction->credit_amount,
                'balance' => $transaction->balance,
                'description' => $transaction->description,
                'payment_method' => null,
                'payment_date' => null,
            ]);
        }

        // Add payment records
        foreach ($paymentRecords as $payment) {
            $allTransactions->push([
                'id' => 'payment_' . $payment->id,
                'date' => $payment->payment_date,
                'transaction_type' => 'payment',
                'reference_type' => 'payment',
                'reference_id' => $payment->id,
                'reference_number' => $payment->payment_number,
                'debit_amount' => 0,
                'credit_amount' => $payment->amount,
                'balance' => null, // Will be calculated
                'description' => "Payment via " . $payment->getPaymentMethodDescription(),
                'payment_method' => $payment->payment_method,
                'payment_date' => $payment->payment_date,
            ]);
        }

        // Sort all transactions by date
        $sortedTransactions = $allTransactions->sortBy('date')->values();

        return [
            'statement' => $statement,
            'transactions' => $sortedTransactions,
            'total_payments' => $statement->getTotalPayments(),
            'remaining_balance' => $statement->getRemainingBalance(),
            'is_fully_paid' => $statement->isFullyPaid(),
        ];
    }

    /**
     * Get opening balance for a supplier before a specific date
     */
    private function getOpeningBalance(string $supplierId, Carbon $date): float
    {
        $lastEntry = SupplierLedger::where('supplier_id', $supplierId)
            ->where('transaction_date', '<', $date->toDateString())
            ->orderBy('transaction_date', 'desc')
            ->orderBy('created_at', 'desc')
            ->first();

        return $lastEntry ? (float) $lastEntry->balance : 0.00;
    }

    /**
     * Get monthly transactions for a supplier
     */
    private function getMonthlyTransactions(string $supplierId, Carbon $startDate, Carbon $endDate)
    {
        return SupplierLedger::where('supplier_id', $supplierId)
            ->where('transaction_date', '>=', $startDate->toDateString())
            ->where('transaction_date', '<=', $endDate->toDateString())
            ->orderBy('transaction_date', 'asc')
            ->orderBy('created_at', 'asc')
            ->get();
    }

    /**
     * Generate unique statement number
     */
    private function generateStatementNumber(string $branchId, string $month): string
    {
        $year = substr($month, 0, 4);
        $monthNum = substr($month, 5, 2);

        // Get next sequence number for this month (with branch isolation)
        $lastStatement = SupplierMonthlyStatement::where('statement_number', 'LIKE', "STMT-{$year}-{$monthNum}-%")
            ->where('branch_id', $branchId)
            ->orderBy('statement_number', 'desc')
            ->first();

        $sequence = 1;
        if ($lastStatement) {
            $lastNumber = substr($lastStatement->statement_number, -3);
            $sequence = intval($lastNumber) + 1;
        }

        return "STMT-{$year}-{$monthNum}-" . str_pad($sequence, 3, '0', STR_PAD_LEFT);
    }

    /**
     * Generate unique payment number
     */
    private function generatePaymentNumber(string $branchId): string
    {
        $prefix = 'PAY-' . now()->format('Ymd') . '-';
        
        $lastPayment = SupplierMonthlyPayment::where('payment_number', 'LIKE', $prefix . '%')
            ->where('branch_id', $branchId)
            ->orderBy('payment_number', 'desc')
            ->first();

        $nextNumber = 1;
        if ($lastPayment && str_starts_with($lastPayment->payment_number, $prefix)) {
            $lastNumber = (int) substr($lastPayment->payment_number, strlen($prefix));
            $nextNumber = $lastNumber + 1;
        }

        return $prefix . str_pad($nextNumber, 4, '0', STR_PAD_LEFT);
    }

    /**
     * Get monthly statements for a supplier
     */
    public function getSupplierMonthlyStatements(string $supplierId, int $limit = 12): array
    {
        return SupplierMonthlyStatement::where('supplier_id', $supplierId)
            ->orderBy('statement_month', 'desc')
            ->limit($limit)
            ->get()
            ->toArray();
    }

    /**
     * Get monthly statements for a branch
     */
    public function getBranchMonthlyStatements(string $branchId, string $month = null): array
    {
        $query = SupplierMonthlyStatement::where('branch_id', $branchId)
            ->with(['supplier', 'payments']);

        if ($month) {
            $query->where('statement_month', $month);
        }

        return $query->orderBy('statement_month', 'desc')
            ->orderBy('created_at', 'desc')
            ->get()
            ->toArray();
    }
}
