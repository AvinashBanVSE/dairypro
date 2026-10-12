<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Helpers\DateHelper;
use App\Models\Customer;
use App\Services\Accounting\InvoiceGeneratorService;
use Illuminate\Console\Command;

class GenerateMonthlyInvoices extends Command
{
    protected $signature = 'invoices:generate-monthly';

    protected $description = 'Generate monthly invoices for postpaid customers';

    public function __construct(
        private InvoiceGeneratorService $invoiceService
    ) {
        parent::__construct();
    }

    public function handle(): int
    {
        $lastMonth = DateHelper::now()->subMonth()->format('Y-m');

        $this->info("Generating invoices for {$lastMonth}...");

        // Get postpaid customers with deliveries last month
        $customers = Customer::query()
            ->whereHas('subscriptions', function ($query) {
                $query->where('billing_type', 'postpaid')
                    ->where('is_active', true);
            })
            ->get();

        $generated = 0;
        $errors = 0;

        foreach ($customers as $customer) {
            try {
                $invoice = $this->invoiceService->generateMonthly($customer, $lastMonth);
                $this->line("Generated invoice {$invoice->invoice_number} for {$customer->name}");
                $generated++;
            } catch (\Exception $e) {
                $this->error("Failed for {$customer->name}: {$e->getMessage()}");
                $errors++;
            }
        }

        $this->info("Generated {$generated} invoices");
        if ($errors > 0) {
            $this->warn("{$errors} errors encountered");
        }

        return Command::SUCCESS;
    }
}
