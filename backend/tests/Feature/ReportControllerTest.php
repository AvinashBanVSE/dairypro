<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Models\Branch;
use App\Models\Customer;
use App\Models\CustomerLedger;
use App\Models\Delivery;
use App\Models\Invoice;
use App\Models\Inventory;
use App\Models\ProductVariant;
use App\Models\StockMovement;
use App\Models\User;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;
use Tests\TestHelpers;

/**
 * API tests for the Report endpoints:
 * - GET  /api/v1/reports/stats
 * - GET  /api/v1/reports/sales-trend
 * - GET  /api/v1/reports/delivery-status
 * - GET  /api/v1/reports/top-products
 * - GET  /api/v1/reports/deliveries
 * - GET  /api/v1/reports/sales
 * - GET  /api/v1/reports/stock-movements
 * - GET  /api/v1/reports/customer-aging
 * - GET  /api/v1/reports/stock-levels
 * - GET  /api/v1/reports/invoices
 * - POST /api/v1/reports/export
 *
 * All routes sit behind the `can:view-reports` gate
 * (business_owner / manager / accountant / portal_owner).
 */
#[Group('reports')]
class ReportControllerTest extends TestCase
{
    use RefreshDatabase, TestHelpers;

    protected Branch $branch;

    protected User $manager;

    protected User $owner;

    protected Customer $customer;

    protected ProductVariant $product;

    protected function setUp(): void
    {
        parent::setUp();
        $this->artisan('migrate');

        $this->branch = $this->createBranch();
        $this->manager = $this->createUser($this->branch, ['manager'], ['phone' => '9888000011']);
        $this->owner = $this->createUser($this->branch, ['business_owner'], ['phone' => '9888000012']);
        $this->customer = $this->createCustomer($this->branch);
        $this->product = $this->createProduct();
    }

    private function createDeliveredDelivery(): Delivery
    {
        return $this->createDelivery($this->customer, $this->product, [
            'status' => 'delivered',
            'total_amount' => 120.00,
            'delivery_date' => Carbon::today()->toDateString(),
        ]);
    }

    private function createCounterSale(float $amount = 250.00): void
    {
        $saleId = DB::table('counter_sales')->insertGetId([
            'id' => DB::raw('uuid_generate_v7()'),
            'branch_id' => $this->branch->id,
            'business_id' => $this->branch->business_id,
            'customer_id' => $this->customer->id,
            'sale_date' => Carbon::today()->toDateString(),
            'total_amount' => $amount,
            'payment_method' => 'cash',
            'payment_status' => 'paid',
            'created_by' => $this->manager->id,
        ], 'id');

        DB::table('counter_sale_items')->insert([
            'id' => DB::raw('uuid_generate_v7()'),
            'branch_id' => $this->branch->id,
            'business_id' => $this->branch->business_id,
            'counter_sale_id' => $saleId,
            'product_variant_id' => $this->product->id,
            'package_quantity' => 2,
            'unit_price' => $amount / 2,
            'total_amount' => $amount,
        ]);
    }

    private function createLedgerEntry(array $overrides = []): CustomerLedger
    {
        return CustomerLedger::create(array_merge([
            'business_id' => $this->branch->business_id,
            'branch_id' => $this->branch->id,
            'customer_id' => $this->customer->id,
            'transaction_date' => Carbon::today()->toDateString(),
            'transaction_type' => 'invoice',
            'description' => 'Test invoice',
            'debit_amount' => 500,
            'credit_amount' => 0,
            'balance' => 500,
        ], $overrides));
    }

    private function createInventoryRecord(int $packageCount = 10): Inventory
    {
        $this->createInventory($this->branch, $this->product, $packageCount);

        return Inventory::where('branch_id', $this->branch->id)
            ->where('product_variant_id', $this->product->id)
            ->firstOrFail();
    }

    private function createStockMovement(Inventory $inventory): StockMovement
    {
        return StockMovement::create([
            'business_id' => $this->branch->business_id,
            'branch_id' => $this->branch->id,
            'inventory_id' => $inventory->id,
            'movement_type' => 'opening_stock',
            'package_change' => 10,
            'package_count_before' => 0,
            'package_count_after' => 10,
            'reason' => 'opening balance',
            'created_by' => $this->manager->id,
        ]);
    }

    // ---------------------------------------------------------------------
    // stats
    // ---------------------------------------------------------------------

    #[Test]
    public function manager_can_get_dashboard_stats(): void
    {
        $this->createDeliveredDelivery();
        $this->createCounterSale();
        $this->createInventory($this->branch, $this->product, 100);

        // Subscription for active subscriber count
        $this->createSubscription($this->customer, $this->product);

        $this->actingAsUser($this->manager);

        $this->getJson('/api/v1/reports/stats?date_from=' . Carbon::today()->toDateString() . '&date_to=' . Carbon::today()->toDateString())
            ->assertStatus(200)
            ->assertJsonPath('success', true)
            ->assertJsonStructure([
                'data' => [
                    'sales' => ['today', 'week', 'month', 'growth', 'currency'],
                    'deliveries' => ['total', 'completed', 'pending', 'failed', 'completion_rate'],
                    'customers' => ['total', 'active', 'new_this_month'],
                    'inventory' => ['total_products', 'low_stock', 'out_of_stock'],
                    'meta' => ['date_range', 'branch_id', 'generated_at'],
                ],
            ]);
    }

    #[Test]
    public function stats_requires_date_range(): void
    {
        $this->actingAsUser($this->manager);

        $this->getJson('/api/v1/reports/stats')
            ->assertStatus(422);
    }

    #[Test]
    public function owner_can_get_stats_with_branch_filter(): void
    {
        $this->actingAsUser($this->owner);

        $this->getJson('/api/v1/reports/stats?date_from=' . Carbon::today()->toDateString() . '&date_to=' . Carbon::today()->toDateString() . '&branch_id=' . $this->branch->id)
            ->assertStatus(200)
            ->assertJsonPath('data.meta.branch_id', $this->branch->id);
    }

    // ---------------------------------------------------------------------
    // sales-trend
    // ---------------------------------------------------------------------

    #[Test]
    public function manager_can_get_sales_trend(): void
    {
        $this->createDeliveredDelivery();
        $this->createCounterSale();

        $this->actingAsUser($this->manager);

        $this->getJson('/api/v1/reports/sales-trend?date_from=' . Carbon::today()->toDateString() . '&date_to=' . Carbon::today()->toDateString())
            ->assertStatus(200)
            ->assertJsonPath('success', true)
            ->assertJsonStructure([
                'data' => [
                    'data' => [['date', 'label', 'sales', 'deliveries', 'counter_sales', 'subscription_sales']],
                    'meta' => ['date_range', 'group_by', 'branch_id'],
                ],
            ]);
    }

    #[Test]
    public function sales_trend_rejects_invalid_interval(): void
    {
        $this->actingAsUser($this->manager);

        $this->getJson('/api/v1/reports/sales-trend?date_from=2026-01-01&date_to=2026-01-31&group_by=hourly')
            ->assertStatus(422);
    }

    // ---------------------------------------------------------------------
    // delivery-status
    // ---------------------------------------------------------------------

    #[Test]
    public function manager_can_get_delivery_status_distribution(): void
    {
        $this->createDeliveredDelivery();

        $this->actingAsUser($this->manager);

        $this->getJson('/api/v1/reports/delivery-status?date_from=' . Carbon::today()->toDateString() . '&date_to=' . Carbon::today()->toDateString())
            ->assertStatus(200)
            ->assertJsonPath('success', true)
            ->assertJsonStructure([
                'data' => [
                    'data' => [['status', 'count', 'percentage', 'total_amount']],
                    'meta' => ['total_deliveries', 'date_range', 'branch_id'],
                ],
            ])
            ->assertJsonPath('data.meta.total_deliveries', 1);
    }

    #[Test]
    public function delivery_status_requires_date_range(): void
    {
        $this->actingAsUser($this->manager);

        $this->getJson('/api/v1/reports/delivery-status')
            ->assertStatus(422);
    }

    // ---------------------------------------------------------------------
    // top-products
    // ---------------------------------------------------------------------

    #[Test]
    public function manager_can_get_top_products(): void
    {
        $this->createDeliveredDelivery();
        $this->createCounterSale();

        $this->actingAsUser($this->manager);

        $this->getJson('/api/v1/reports/top-products?limit=10')
            ->assertStatus(200)
            ->assertJsonPath('success', true)
            ->assertJsonStructure([
                'data' => [
                    'data' => [['product_id', 'product_name', 'sales_units', 'revenue']],
                    'meta' => ['limit', 'date_range', 'branch_id'],
                ],
            ]);
    }

    #[Test]
    public function top_products_rejects_limit_over_50(): void
    {
        $this->actingAsUser($this->manager);

        $this->getJson('/api/v1/reports/top-products?limit=100')
            ->assertStatus(422);
    }

    // ---------------------------------------------------------------------
    // deliveries report
    // ---------------------------------------------------------------------

    #[Test]
    public function manager_can_get_deliveries_report(): void
    {
        $this->createDeliveredDelivery();

        $this->actingAsUser($this->manager);

        $this->getJson('/api/v1/reports/deliveries')
            ->assertStatus(200)
            ->assertJsonPath('success', true)
            ->assertJsonStructure([
                'data' => [
                    'deliveries' => [],
                    'summary' => [],
                    'total_count',
                    'total_amount',
                ],
            ])
            ->assertJsonPath('data.total_count', 1);
    }

    #[Test]
    public function deliveries_report_can_filter_by_status_and_slot(): void
    {
        $this->createDeliveredDelivery();

        $this->actingAsUser($this->manager);

        $this->getJson('/api/v1/reports/deliveries?status=delivered&slot=morning')
            ->assertStatus(200)
            ->assertJsonPath('data.total_count', 1);

        $this->getJson('/api/v1/reports/deliveries?status=failed')
            ->assertStatus(200)
            ->assertJsonPath('data.total_count', 0);
    }

    #[Test]
    public function deliveries_report_rejects_invalid_status(): void
    {
        $this->actingAsUser($this->manager);

        $this->getJson('/api/v1/reports/deliveries?status=bogus')
            ->assertStatus(422);
    }

    // ---------------------------------------------------------------------
    // sales report
    // ---------------------------------------------------------------------

    #[Test]
    public function manager_can_get_sales_report(): void
    {
        $this->createDeliveredDelivery();
        $this->createCounterSale(300.00);

        $this->actingAsUser($this->manager);

        $this->getJson('/api/v1/reports/sales')
            ->assertStatus(200)
            ->assertJsonPath('success', true)
            ->assertJsonStructure([
                'data' => [
                    'counter_sales' => ['items', 'total_count', 'total_amount'],
                    'subscription_deliveries' => ['items', 'total_count', 'total_amount'],
                    'summary' => ['total_transactions', 'total_amount', 'date_range'],
                ],
            ])
            ->assertJsonPath('data.summary.total_transactions', 2);
    }

    #[Test]
    public function sales_report_rejects_invalid_type(): void
    {
        $this->actingAsUser($this->manager);

        $this->getJson('/api/v1/reports/sales?type=bogus')
            ->assertStatus(422);
    }

    // ---------------------------------------------------------------------
    // stock-movements
    // ---------------------------------------------------------------------

    #[Test]
    public function manager_can_get_stock_movements(): void
    {
        $inventory = $this->createInventoryRecord();
        $this->createStockMovement($inventory);

        $this->actingAsUser($this->manager);

        $this->getJson('/api/v1/reports/stock-movements?branch_id=' . $this->branch->id)
            ->assertStatus(200)
            ->assertJsonPath('success', true)
            ->assertJsonStructure(['data' => []]);
    }

    #[Test]
    public function stock_movements_requires_branch_id(): void
    {
        $this->actingAsUser($this->manager);

        $this->getJson('/api/v1/reports/stock-movements')
            ->assertStatus(422);
    }

    // ---------------------------------------------------------------------
    // customer-aging
    // ---------------------------------------------------------------------

    #[Test]
    public function manager_can_get_customer_aging(): void
    {
        $this->createLedgerEntry();
        // Give customer an overdue invoice so days_overdue is computed
        Invoice::create([
            'business_id' => $this->branch->business_id,
            'branch_id' => $this->branch->id,
            'customer_id' => $this->customer->id,
            'invoice_number' => 'INV-AGING-001',
            'invoice_month' => Carbon::today()->subMonth()->format('Y-m'),
            'billing_period_start' => Carbon::today()->subMonth()->startOfMonth()->toDateString(),
            'billing_period_end' => Carbon::today()->subMonth()->endOfMonth()->toDateString(),
            'total_amount' => 500,
            'paid_amount' => 0,
            'balance' => 500,
            'status' => 'overdue',
            'due_date' => Carbon::today()->subDays(15)->toDateString(),
        ]);

        $this->actingAsUser($this->manager);

        $this->getJson('/api/v1/reports/customer-aging')
            ->assertStatus(200)
            ->assertJsonPath('success', true)
            ->assertJsonStructure([
                'data' => [
                    'customers' => [['customer_id', 'customer_name', 'customer_code', 'phone', 'outstanding_balance', 'days_overdue', 'last_transaction_date']],
                    'summary' => ['total_customers', 'total_outstanding', 'average_balance'],
                ],
            ])
            ->assertJsonPath('data.summary.total_customers', 1);
    }

    #[Test]
    public function customer_aging_can_filter_by_days_overdue(): void
    {
        $this->createLedgerEntry();

        $this->actingAsUser($this->manager);

        $this->getJson('/api/v1/reports/customer-aging?days_overdue=999')
            ->assertStatus(200)
            ->assertJsonPath('data.customers', []);
    }

    #[Test]
    public function customer_aging_rejects_negative_days(): void
    {
        $this->actingAsUser($this->manager);

        $this->getJson('/api/v1/reports/customer-aging?days_overdue=-5')
            ->assertStatus(422);
    }

    // ---------------------------------------------------------------------
    // stock-levels
    // ---------------------------------------------------------------------

    #[Test]
    public function manager_can_get_stock_levels(): void
    {
        $this->createInventoryRecord(100);

        $this->actingAsUser($this->manager);

        $this->getJson('/api/v1/reports/stock-levels?branch_id=' . $this->branch->id)
            ->assertStatus(200)
            ->assertJsonPath('success', true)
            ->assertJsonStructure([
                'data' => [
                    'stock_levels' => [],
                    'summary' => ['total_items', 'low_stock_items', 'out_of_stock_items'],
                ],
            ]);
    }

    #[Test]
    public function stock_levels_can_filter_low_stock_only(): void
    {
        $this->createInventoryRecord(3); // below threshold 10

        $this->actingAsUser($this->manager);

        $this->getJson('/api/v1/reports/stock-levels?branch_id=' . $this->branch->id . '&low_stock_only=1')
            ->assertStatus(200)
            ->assertJsonPath('data.summary.total_items', 1)
            ->assertJsonPath('data.summary.low_stock_items', 1);
    }

    #[Test]
    public function stock_levels_requires_branch_id(): void
    {
        $this->actingAsUser($this->manager);

        $this->getJson('/api/v1/reports/stock-levels')
            ->assertStatus(422);
    }

    // ---------------------------------------------------------------------
    // invoices report
    // ---------------------------------------------------------------------

    #[Test]
    public function manager_can_get_invoices_report(): void
    {
        $this->customer->invoices()->create([
            'business_id' => $this->branch->business_id,
            'branch_id' => $this->branch->id,
            'invoice_number' => 'INV-REP-001',
            'invoice_month' => Carbon::today()->format('Y-m'),
            'billing_period_start' => Carbon::today()->startOfMonth()->toDateString(),
            'billing_period_end' => Carbon::today()->endOfMonth()->toDateString(),
            'total_amount' => 1000,
            'paid_amount' => 400,
            'balance' => 600,
            'status' => 'partially_paid',
            'due_date' => Carbon::today()->addWeek()->toDateString(),
        ]);

        $this->actingAsUser($this->manager);

        $this->getJson('/api/v1/reports/invoices')
            ->assertStatus(200)
            ->assertJsonPath('success', true)
            ->assertJsonStructure([
                'data' => [
                    'invoices' => ['data'],
                    'summary' => ['total_invoices', 'total_amount', 'paid_amount', 'outstanding_amount'],
                ],
            ])
            ->assertJsonPath('data.summary.total_invoices', 1)
            ->assertJsonPath('data.summary.outstanding_amount', 600);
    }

    #[Test]
    public function invoices_report_can_filter_by_month_and_status(): void
    {
        $this->customer->invoices()->create([
            'business_id' => $this->branch->business_id,
            'branch_id' => $this->branch->id,
            'invoice_number' => 'INV-REP-002',
            'invoice_month' => Carbon::today()->format('Y-m'),
            'billing_period_start' => Carbon::today()->startOfMonth()->toDateString(),
            'billing_period_end' => Carbon::today()->endOfMonth()->toDateString(),
            'total_amount' => 500,
            'paid_amount' => 500,
            'balance' => 0,
            'status' => 'paid',
            'due_date' => Carbon::today()->toDateString(),
        ]);

        $this->actingAsUser($this->manager);

        $this->getJson('/api/v1/reports/invoices?month=' . Carbon::today()->format('Y-m') . '&status=paid')
            ->assertStatus(200)
            ->assertJsonPath('data.summary.total_invoices', 1);

        $this->getJson('/api/v1/reports/invoices?month=' . Carbon::today()->format('Y-m') . '&status=draft')
            ->assertStatus(200)
            ->assertJsonPath('data.summary.total_invoices', 0);
    }

    #[Test]
    public function invoices_report_rejects_invalid_month_format(): void
    {
        $this->actingAsUser($this->manager);

        $this->getJson('/api/v1/reports/invoices?month=2026/01')
            ->assertStatus(422);
    }

    // ---------------------------------------------------------------------
    // export
    // ---------------------------------------------------------------------

    #[Test]
    public function manager_can_export_deliveries_csv(): void
    {
        $this->createDeliveredDelivery();

        $this->actingAsUser($this->manager);

        $this->postJson('/api/v1/reports/export', [
            'report_type' => 'deliveries',
            'format' => 'csv',
        ])
            ->assertStatus(200)
            ->assertJsonPath('success', true)
            ->assertJsonStructure([
                'data' => ['download_url', 'filename'],
            ]);
    }

    #[Test]
    public function export_validates_report_type(): void
    {
        $this->actingAsUser($this->manager);

        $this->postJson('/api/v1/reports/export', [
            'report_type' => 'bogus',
            'format' => 'csv',
        ])
            ->assertStatus(422);
    }

    #[Test]
    public function export_validates_format(): void
    {
        $this->actingAsUser($this->manager);

        $this->postJson('/api/v1/reports/export', [
            'report_type' => 'sales',
            'format' => 'xml',
        ])
            ->assertStatus(422);
    }

    // ---------------------------------------------------------------------
    // authorization
    // ---------------------------------------------------------------------

    #[Test]
    public function unauthenticated_request_is_rejected(): void
    {
        // setUp's createCustomer() helper sets a temp user via Auth::setUser().
        // Forget resolved guards so the request really is unauthenticated.
        $this->app['auth']->forgetGuards();

        $this->getJson('/api/v1/reports/stats?date_from=2026-01-01&date_to=2026-01-31')
            ->assertStatus(401);
    }

    #[Test]
    public function delivery_staff_cannot_view_reports(): void
    {
        $staff = $this->createUser($this->branch, ['delivery_staff'], ['phone' => '9888000013']);
        $this->actingAsUser($staff);

        $this->getJson('/api/v1/reports/stats?date_from=2026-01-01&date_to=2026-01-31')
            ->assertStatus(403);
    }
}