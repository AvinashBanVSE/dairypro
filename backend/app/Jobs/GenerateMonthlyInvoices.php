<?php

declare(strict_types=1);

namespace App\Jobs;

use App\Helpers\DateHelper;
use App\Models\Customer;
use App\Models\Delivery;
use App\Models\Invoice;
use App\Models\InvoiceItem;
use Carbon\Carbon;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

class GenerateMonthlyInvoices implements ShouldQueue
{
    use Queueable;

    private Carbon $billingMonth;

    /**
     * Create a new job instance.
     */
    public function __construct(?Carbon $billingMonth = null)
    {
        $this->billingMonth = $billingMonth ?? DateHelper::now()->subMonth();
    }

    /**
     * Execute the job.
     */
    public function handle(): void
    {
        try {
            Log::info('Starting monthly invoice generation', [
                'billing_month' => $this->billingMonth->format('Y-m'),
            ]);

            $startDate = $this->billingMonth->copy()->startOfMonth();
            $endDate = $this->billingMonth->copy()->endOfMonth();

            // Get customers with postpaid deliveries in the billing month
            $customersWithDeliveries = $this->getCustomersWithPostpaidDeliveries($startDate, $endDate);

            $invoicesGenerated = 0;
            $totalAmount = 0;

            DB::transaction(function () use ($customersWithDeliveries, $startDate, $endDate, &$invoicesGenerated, &$totalAmount) {
                foreach ($customersWithDeliveries as $customerId) {
                    $invoiceData = $this->generateInvoiceForCustomer($customerId, $startDate, $endDate);

                    if ($invoiceData) {
                        $invoicesGenerated++;
                        $totalAmount += $invoiceData['total_amount'];
                    }
                }
            });

            Log::info('Monthly invoices generated successfully', [
                'billing_month' => $this->billingMonth->format('Y-m'),
                'invoices_generated' => $invoicesGenerated,
                'total_amount' => $totalAmount,
            ]);

        } catch (\Exception $e) {
            Log::error('Failed to generate monthly invoices', [
                'billing_month' => $this->billingMonth->format('Y-m'),
                'error' => $e->getMessage(),
                'trace' => $e->getTraceAsString(),
            ]);

            throw $e;
        }
    }

    /**
     * Get customers with postpaid deliveries in the billing period
     */
    private function getCustomersWithPostpaidDeliveries(Carbon $startDate, Carbon $endDate): array
    {
        return Delivery::join('subscriptions', 'deliveries.subscription_id', '=', 'subscriptions.id')
            ->where('subscriptions.billing_type', 'postpaid')
            ->where('deliveries.status', 'delivered')
            ->whereBetween('deliveries.delivery_date', [$startDate->toDateString(), $endDate->toDateString()])
            ->distinct('deliveries.customer_id')
            ->pluck('deliveries.customer_id')
            ->toArray();
    }

    /**
     * Generate invoice for a specific customer
     */
    private function generateInvoiceForCustomer(string $customerId, Carbon $startDate, Carbon $endDate): ?array
    {
        $customer = Customer::find($customerId);
        if (! $customer) {
            return null;
        }

        // Check if invoice already exists for this month
        $existingInvoice = Invoice::where('customer_id', $customerId)
            ->where('invoice_month', $this->billingMonth->format('Y-m'))
            ->first();

        if ($existingInvoice) {
            Log::info('Invoice already exists for customer', [
                'customer_id' => $customerId,
                'billing_month' => $this->billingMonth->format('Y-m'),
            ]);

            return null;
        }

        // Get delivered postpaid deliveries for the month
        $deliveries = Delivery::join('subscriptions', 'deliveries.subscription_id', '=', 'subscriptions.id')
            ->where('deliveries.customer_id', $customerId)
            ->where('subscriptions.billing_type', 'postpaid')
            ->where('deliveries.status', 'delivered')
            ->whereBetween('deliveries.delivery_date', [$startDate->toDateString(), $endDate->toDateString()])
            ->select('deliveries.*')
            ->get();

        if ($deliveries->isEmpty()) {
            return null;
        }

        // Calculate total amount
        $totalAmount = $deliveries->sum(function ($delivery) {
            return $delivery->getActualDeliveredAmount();
        });

        // Generate invoice number
        $invoiceNumber = $this->generateInvoiceNumber($customer->branch_id, $this->billingMonth);

        // Create invoice
        $invoice = Invoice::create([
            'customer_id' => $customerId,
            'invoice_number' => $invoiceNumber,
            'invoice_month' => $this->billingMonth->format('Y-m'),
            'billing_period_start' => $startDate->toDateString(),
            'billing_period_end' => $endDate->toDateString(),
            'total_amount' => $totalAmount,
            'paid_amount' => 0,
            'balance' => $totalAmount,
            'status' => 'pending',
            'issued_at' => now(),
            'due_date' => now()->addDays(30)->toDateString(),
        ]);

        // Create invoice items
        foreach ($deliveries as $delivery) {
            InvoiceItem::create([
                'invoice_id' => $invoice->id,
                'item_type' => 'delivery',
                'reference_id' => $delivery->id,
                'item_date' => $delivery->delivery_date,
                'description' => $delivery->productVariant->name ?? 'Product',
                'quantity' => $delivery->delivered_quantity ?? $delivery->quantity,
                'unit_price' => $delivery->unit_price,
                'amount' => $delivery->getActualDeliveredAmount(),
            ]);
        }

        Log::info('Invoice generated for customer', [
            'customer_id' => $customerId,
            'invoice_id' => $invoice->id,
            'invoice_number' => $invoiceNumber,
            'total_amount' => $totalAmount,
            'deliveries_count' => $deliveries->count(),
        ]);

        return [
            'invoice_id' => $invoice->id,
            'total_amount' => $totalAmount,
            'deliveries_count' => $deliveries->count(),
        ];
    }

    /**
     * Generate unique invoice number
     */
    private function generateInvoiceNumber(string $branchId, Carbon $month): string
    {
        $prefix = 'INV-'.$month->format('Ym').'-';

        $lastInvoice = Invoice::join('customers', 'invoices.customer_id', '=', 'customers.id')
            ->where('customers.branch_id', $branchId)
            ->where('invoices.invoice_month', $month->format('Y-m'))
            ->orderBy('invoices.created_at', 'desc')
            ->first();

        $nextNumber = 1;
        if ($lastInvoice && str_starts_with($lastInvoice->invoice_number, $prefix)) {
            $lastNumber = (int) substr($lastInvoice->invoice_number, strlen($prefix));
            $nextNumber = $lastNumber + 1;
        }

        return $prefix.str_pad((string) $nextNumber, 4, '0', STR_PAD_LEFT);
    }

    /**
     * Get the tags that should be assigned to the job.
     */
    public function tags(): array
    {
        return [
            'invoice-generation',
            'month:'.$this->billingMonth->format('Y-m'),
        ];
    }
}
