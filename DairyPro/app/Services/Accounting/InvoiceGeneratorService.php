<?php

declare(strict_types=1);

namespace App\Services\Accounting;

use App\Enums\InvoiceStatus;
use App\Exceptions\InvoiceGenerationException;
use App\Models\CounterSale;
use App\Models\Customer;
use App\Models\Delivery;
use App\Models\Invoice;
use App\Models\InvoiceItem;
use App\Services\Billing\PriceCalculatorService;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;

/**
 * InvoiceGeneratorService - Monthly invoice generation and management
 *
 * Aggregates monthly deliveries and counter sales into customer invoices.
 * Core billing component integrating transaction data into formal billing documents.
 *
 * Invoice Generation Algorithm:
 * 1. Validate month period and check for existing invoice
 * 2. Query all delivered orders for month (deliveries + unpaid counter sales)
 * 3. Calculate total billable amount (only delivered status, exclude failed)
 * 4. Generate unique invoice number (INV-YYYY-MM-###)
 * 5. Create invoice record with draft status
 * 6. Create invoice items for each delivery/sale
 * 7. Set due date (configurable, default 15 days)
 *
 * Branch Isolation:
 * - All queries filtered by customer.branch_id
 * - Invoice numbers scoped per branch
 * - Prevents cross-branch invoice generation
 *
 * Billing Rules:
 * - Only DELIVERED deliveries are billed (failed deliveries excluded)
 * - Counter sales included only if payment_status != 'paid'
 * - Partial deliveries billed at actual delivered quantity
 * - Invoice items reference original transactions
 *
 * Invoice States:
 * - draft: Generated but not finalized
 * - pending: Finalized/issued to customer (awaiting payment)
 * - partially_paid: Payment received but balance remains
 * - paid: Fully paid
 * - overdue: Past due date
 * - cancelled: Invalidated invoice
 *
 * @see App\Models\Invoice
 * @see App\Models\InvoiceItem
 */
class InvoiceGeneratorService
{
    public function __construct(
        private PriceCalculatorService $priceCalculator
    ) {}

    /**
     * Generate monthly invoice for a customer
     */
    public function generateMonthly(Customer $customer, string $month): Invoice
    {
        $monthDate = Carbon::parse($month.'-01');
        $startDate = $monthDate->copy()->startOfMonth();
        $endDate = $monthDate->copy()->endOfMonth();

        DB::transaction(function () use ($customer, $month, $startDate, $endDate) {
            // Check if invoice already exists for this customer and month (with branch isolation)
            $existingInvoice = Invoice::where('customer_id', $customer->id)
                ->where('invoice_month', $month)
                ->whereHas('customer', function ($query) use ($customer) {
                    $query->where('branch_id', $customer->branch_id);
                })
                ->first();

            if ($existingInvoice) {
                throw new InvoiceGenerationException("Invoice already exists for {$month}");
            }

            // Get all deliveries for the month (with branch isolation)
            $deliveries = Delivery::query()
                ->where('customer_id', $customer->id)
                ->where('branch_id', $customer->branch_id)
                ->where('delivery_date', '>=', $startDate->toDateString())
                ->where('delivery_date', '<=', $endDate->toDateString())
                ->with('productVariant')
                ->get();

            // Get all counter sales for the month (with branch isolation)
            $counterSales = CounterSale::query()
                ->where('customer_id', $customer->id)
                ->where('branch_id', $customer->branch_id)
                ->where('sale_date', '>=', $startDate->toDateString())
                ->where('sale_date', '<=', $endDate->toDateString())
                ->where('payment_status', '!=', 'paid') // include only credit sales
                ->with(['items.productVariant'])
                ->get();

            if ($deliveries->isEmpty() && $counterSales->isEmpty()) {
                throw new InvoiceGenerationException("No billable items found for {$month}");
            }

            $totalAmount = 0;

            // Build line items first so per-item tax can be computed.
            $business = $customer->business;
            $hasGstin = $business?->hasGstin() ?? false;
            $defaultGstRate = $business?->getGstRate();

            $lineItems = [];

            foreach ($deliveries as $delivery) {
                if ($delivery->status !== 'delivered') {
                    continue; // Failed/cancelled deliveries are never billed (Rule R27)
                }
                if (in_array($delivery->subscription?->billing_type, ['prepaid', 'pay_per_parcel'], true)) {
                    // Skip already-collected deliveries (same rule as the totals loop).
                    continue;
                }

                $amount = $delivery->getActualDeliveredAmount();
                $tax = $this->calculateItemTax($amount, $delivery->productVariant, $hasGstin, $defaultGstRate);

                $lineItems[] = [
                    'item_type' => 'delivery',
                    'reference_id' => $delivery->id,
                    'item_date' => $delivery->delivery_date,
                    'description' => $this->buildDeliveryDescription($delivery),
                    'quantity' => $delivery->delivered_package_count ?? $delivery->package_quantity,
                    'unit_price' => $delivery->unit_price,
                    'amount' => $amount,
                    'hsn_code' => $tax['hsn_code'],
                    'gst_rate' => $tax['gst_rate'],
                    'tax_amount' => $tax['tax_amount'],
                ];
            }

            foreach ($counterSales as $sale) {
                if ($sale->items->isEmpty()) {
                    $amount = (float) $sale->total_amount;
                    $tax = $this->calculateItemTax($amount, null, $hasGstin, $defaultGstRate);

                    $lineItems[] = [
                        'item_type' => 'counter_sale',
                        'reference_id' => $sale->id,
                        'item_date' => $sale->sale_date,
                        'description' => 'Counter Sale',
                        'quantity' => 1,
                        'unit_price' => $amount,
                        'amount' => $amount,
                        'hsn_code' => $tax['hsn_code'],
                        'gst_rate' => $tax['gst_rate'],
                        'tax_amount' => $tax['tax_amount'],
                    ];

                    continue;
                }

                foreach ($sale->items as $item) {
                    $unitShort = $item->productVariant?->getContentUnitShort() ?? '';
                    $qty = $item->package_quantity;
                    $amount = (float) $item->total_amount;
                    $tax = $this->calculateItemTax($amount, $item->productVariant, $hasGstin, $defaultGstRate);

                    $lineItems[] = [
                        'item_type' => 'counter_sale',
                        'reference_id' => $item->id,
                        'item_date' => $sale->sale_date,
                        'description' => "Counter Sale: {$item->productVariant->name} ({$qty} {$unitShort})",
                        'quantity' => $qty,
                        'unit_price' => $item->unit_price,
                        'amount' => $amount,
                        'hsn_code' => $tax['hsn_code'],
                        'gst_rate' => $tax['gst_rate'],
                        'tax_amount' => $tax['tax_amount'],
                    ];
                }
            }

            $subtotal = 0.00;
            $taxAmount = 0.00;
            foreach ($lineItems as $lineItem) {
                $subtotal += $lineItem['amount'];
                $taxAmount += $lineItem['tax_amount'];
            }

            if ($subtotal <= 0) {
                throw new InvoiceGenerationException("No billable amount for {$month}");
            }

            $totalAmount = round($subtotal + $taxAmount, 2);
            $gstRate = $taxAmount > 0 ? $defaultGstRate : null;

            // Generate invoice number
            $invoiceNumber = $this->generateInvoiceNumber($customer, $month);

            // Get due date from settings (default 15 days)
            // Calculate from first day of next month (invoice month + 1)
            $dueDays = config('invoice.due_days', 15);
            $dueDate = $endDate->copy()->addDay()->addDays($dueDays);  // End of month + 1 day + due days

            // Create invoice
            $invoice = Invoice::create([
                'branch_id' => $customer->branch_id,
                'business_id' => $customer->business_id,
                'customer_id' => $customer->id,
                'invoice_number' => $invoiceNumber,
                'invoice_month' => $month,
                'billing_period_start' => $startDate->toDateString(),
                'billing_period_end' => $endDate->toDateString(),
                'total_amount' => $totalAmount,
                'tax_amount' => $taxAmount,
                'gst_rate' => $gstRate,
                'paid_amount' => 0,
                'balance' => $totalAmount,
                'status' => 'draft',
                'due_date' => $dueDate->toDateString(),
            ]);

            // Create invoice items
            foreach ($lineItems as $lineItem) {
                InvoiceItem::create([
                    'branch_id' => $customer->branch_id,
                    'business_id' => $customer->business_id,
                    'invoice_id' => $invoice->id,
                    'item_type' => $lineItem['item_type'],
                    'reference_id' => $lineItem['reference_id'],
                    'item_date' => $lineItem['item_date'],
                    'description' => $lineItem['description'],
                    'quantity' => $lineItem['quantity'],
                    'unit_price' => $lineItem['unit_price'],
                    'amount' => $lineItem['amount'],
                    'hsn_code' => $lineItem['hsn_code'],
                    'gst_rate' => $lineItem['gst_rate'],
                    'tax_amount' => $lineItem['tax_amount'],
                ]);
            }

            return $invoice;
        });

        return Invoice::where('customer_id', $customer->id)
            ->where('invoice_month', $month)
            ->whereHas('customer', function ($query) use ($customer) {
                $query->where('branch_id', $customer->branch_id);
            })
            ->first();
    }

    /**
     * Generate unique invoice number
     */
    private function generateInvoiceNumber(Customer $customer, string $month): string
    {
        $year = substr($month, 0, 4);
        $monthNum = substr($month, 5, 2);

        // Get next sequence number for this month (with branch isolation)
        $lastInvoice = Invoice::where('invoice_number', 'LIKE', "INV-{$year}-{$monthNum}-%")
            ->whereHas('customer', function ($query) use ($customer) {
                $query->where('branch_id', $customer->branch_id);
            })
            ->orderBy('invoice_number', 'desc')
            ->first();

        $sequence = 1;
        if ($lastInvoice) {
            $lastNumber = substr($lastInvoice->invoice_number, -3);
            $sequence = intval($lastNumber) + 1;
        }

        return "INV-{$year}-{$monthNum}-".str_pad((string) $sequence, 3, '0', STR_PAD_LEFT);
    }

    /**
     * Build delivery description showing partial delivery details
     */
    private function buildDeliveryDescription(Delivery $delivery): string
    {
        $baseDescription = "Delivery: {$delivery->productVariant->name}";
        $unitShort = $delivery->productVariant?->getContentUnitShort() ?? '';
        $ordered = $delivery->package_quantity;
        $delivered = $delivery->delivered_package_count;

        if ($delivered !== null && $delivered != $ordered) {
            // Partial delivery
            $baseDescription .= " ({$delivered}/{$ordered} {$unitShort})";
        } else {
            // Full delivery
            $baseDescription .= " ({$ordered} {$unitShort})";
        }

        return $baseDescription;
    }

    /**
     * Calculate per-item GST tax details.
     *
     * Tax applies only when the business has a valid GSTIN. The product-level
     * GST rate takes precedence; if missing, the business default rate is used.
     */
    private function calculateItemTax(float $amount, $productVariant, bool $hasGstin, ?float $defaultGstRate): array
    {
        $hsnCode = $productVariant?->hsn_code ?? null;
        $productGstRate = isset($productVariant->gst_rate) ? (float) $productVariant->gst_rate : null;
        $gstRate = $productGstRate ?? $defaultGstRate ?? 0.0;

        if (! $hasGstin || $gstRate <= 0) {
            return [
                'hsn_code' => $hsnCode,
                'gst_rate' => null,
                'tax_amount' => 0.00,
            ];
        }

        return [
            'hsn_code' => $hsnCode,
            'gst_rate' => $gstRate,
            'tax_amount' => round($amount * $gstRate / 100, 2),
        ];
    }

    /**
     * Issue invoice (finalize draft and set issued_at)
     */
    public function issueInvoice(string $invoiceId): Invoice
    {
        // Note: This method should include branch isolation in a full implementation
        // For now, assuming the invoice ID is already validated by the controller
        $invoice = Invoice::findOrFail($invoiceId);

        if ($invoice->status !== InvoiceStatus::DRAFT) {
            throw new InvoiceGenerationException('Only draft invoices can be finalized');
        }

        $invoice->update([
            'status' => InvoiceStatus::PENDING,
            'issued_at' => now(),
        ]);

        return $invoice;
    }

    /**
     * Record payment against invoice
     *
     * Audit H4: the invoice row is locked (lockForUpdate) inside the transaction
     * so two concurrent payments cannot both read the same stale paid_amount;
     * the amount is also checked against the remaining balance so an invoice
     * can never be overpaid into a negative balance.
     */
    public function recordInvoicePayment(string $invoiceId, float $amount, string $paymentId): void
    {
        DB::transaction(function () use ($invoiceId, $amount) {
            $invoice = Invoice::where('id', $invoiceId)->lockForUpdate()->firstOrFail();

            if ($invoice->status === InvoiceStatus::PAID) {
                throw new InvoiceGenerationException('Invoice is already fully paid');
            }

            if ($amount <= 0) {
                throw new InvoiceGenerationException('Payment amount must be greater than zero');
            }

            if ($amount > $invoice->balance) {
                throw new InvoiceGenerationException(
                    'Payment amount exceeds invoice balance'
                );
            }

            $newPaidAmount = $invoice->paid_amount + $amount;
            $newBalance = $invoice->total_amount - $newPaidAmount;

            $invoice->update([
                'paid_amount' => $newPaidAmount,
                'balance' => $newBalance,
                'status' => $newBalance <= 0 ? InvoiceStatus::PAID : InvoiceStatus::PARTIALLY_PAID,
            ]);

            // Ledger write removed to avoid double credit; PaymentController already records it
            // Allocation against invoice is handled here via status and balance updates
        });
    }
}
