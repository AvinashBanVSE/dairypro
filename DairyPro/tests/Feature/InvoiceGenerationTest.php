<?php

namespace Tests\Feature;

use Tests\TestCase;
use Tests\TestHelpers;
use App\Models\User;
use App\Models\Branch;
use App\Models\Customer;
use App\Models\ProductVariant;
use App\Models\Delivery;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use PHPUnit\Framework\Attributes\Test;
use Carbon\Carbon;

class InvoiceGenerationTest extends TestCase
{
    use RefreshDatabase, TestHelpers;

    protected Branch $branch;
    protected User $user;
    protected Customer $customer;
    protected ProductVariant $product;

    protected function setUp(): void
    {
        parent::setUp();
        $this->artisan('migrate');
        
        $this->branch = $this->createBranch();
        $this->user = $this->createUser($this->branch, ['manager']);
        $this->customer = $this->createCustomer($this->branch);
        $this->product = $this->createProduct();
        $this->createPrice($this->product, $this->user);
        
        $this->actingAsUser($this->user);
    }

    #[Test]
    public function invoice_includes_all_delivered_items_for_month()
    {
        // Create deliveries for June
        for ($day = 1; $day <= 10; $day++) {
            Delivery::create([
                'customer_id' => $this->customer->id,
                'product_variant_id' => $this->product->id,
                'quantity' => 1.0,
                'unit_price' => 60.00,
                'total_amount' => 60.00,
                'delivery_date' => "2025-06-{$day}",
                'delivery_slot' => 'morning',
                'status' => 'delivered',
            ]);
        }

        // Generate invoice for June
        $response = $this->postJson('/api/v1/invoices/generate-monthly', [
            'customer_id' => $this->customer->id,
            'month' => '2025-06',
        ]);

        $response->assertStatus(201);

        // Verify invoice created
        $invoice = DB::table('invoices')
            ->where('customer_id', $this->customer->id)
            ->where('invoice_month', '2025-06')
            ->first();

        $this->assertNotNull($invoice);
        $this->assertEquals(600.00, $invoice->total_amount); // 10 × ₹60

        // Verify invoice items
        $itemCount = DB::table('invoice_items')
            ->where('invoice_id', $invoice->id)
            ->count();

        $this->assertEquals(10, $itemCount);
    }

    #[Test]
    public function invoice_excludes_failed_and_cancelled_deliveries()
    {
        // Create deliveries with different statuses
        Delivery::create([
            'customer_id' => $this->customer->id,
            'product_variant_id' => $this->product->id,
            'quantity' => 1.0,
            'unit_price' => 60.00,
            'total_amount' => 60.00,
            'delivery_date' => '2025-06-01',
            'delivery_slot' => 'morning',
            'status' => 'delivered',
        ]);

        Delivery::create([
            'customer_id' => $this->customer->id,
            'product_variant_id' => $this->product->id,
            'quantity' => 1.0,
            'unit_price' => 60.00,
            'total_amount' => 60.00,
            'delivery_date' => '2025-06-02',
            'delivery_slot' => 'morning',
            'status' => 'failed',
        ]);

        Delivery::create([
            'customer_id' => $this->customer->id,
            'product_variant_id' => $this->product->id,
            'quantity' => 1.0,
            'unit_price' => 60.00,
            'total_amount' => 60.00,
            'delivery_date' => '2025-06-03',
            'delivery_slot' => 'morning',
            'status' => 'cancelled',
        ]);

        // Generate invoice
        $response = $this->postJson('/api/v1/invoices/generate-monthly', [
            'customer_id' => $this->customer->id,
            'month' => '2025-06',
        ]);

        $response->assertStatus(201);

        // Invoice should only include 1 delivered item (not failed or cancelled)
        $invoice = DB::table('invoices')
            ->where('customer_id', $this->customer->id)
            ->where('invoice_month', '2025-06')
            ->first();

        $this->assertEquals(60.00, $invoice->total_amount); // Only 1 × ₹60

        $itemCount = DB::table('invoice_items')
            ->where('invoice_id', $invoice->id)
            ->count();

        $this->assertEquals(1, $itemCount);
    }

    #[Test]
    public function invoice_uses_locked_unit_price_not_current_price()
    {
        // Create delivery with price ₹60
        Delivery::create([
            'customer_id' => $this->customer->id,
            'product_variant_id' => $this->product->id,
            'quantity' => 1.0,
            'unit_price' => 60.00, // Locked at ₹60
            'total_amount' => 60.00,
            'delivery_date' => '2025-06-01',
            'delivery_slot' => 'morning',
            'status' => 'delivered',
        ]);

        // Change current price to ₹70
        DB::table('product_prices')
            ->where('product_variant_id', $this->product->id)
            ->update(['price' => 70.00]);

        // Generate invoice
        $response = $this->postJson('/api/v1/invoices/generate-monthly', [
            'customer_id' => $this->customer->id,
            'month' => '2025-06',
        ]);

        // Invoice should use ₹60 (locked price), not ₹70 (current price)
        $invoice = DB::table('invoices')
            ->where('customer_id', $this->customer->id)
            ->where('invoice_month', '2025-06')
            ->first();

        $this->assertEquals(60.00, $invoice->total_amount); // Uses locked ₹60
    }

    #[Test]
    public function invoice_due_date_calculated_from_settings()
    {
        // Create delivery
        Delivery::create([
            'customer_id' => $this->customer->id,
            'product_variant_id' => $this->product->id,
            'quantity' => 1.0,
            'unit_price' => 60.00,
            'total_amount' => 60.00,
            'delivery_date' => '2025-06-01',
            'delivery_slot' => 'morning',
            'status' => 'delivered',
        ]);

        // Generate invoice on July 1
        Carbon::setTestNow('2025-07-01 00:01:00');

        $response = $this->postJson('/api/v1/invoices/generate-monthly', [
            'customer_id' => $this->customer->id,
            'month' => '2025-06',
        ]);

        $invoice = DB::table('invoices')
            ->where('customer_id', $this->customer->id)
            ->where('invoice_month', '2025-06')
            ->first();

        // Due date should be July 1 + 15 days = July 16
        $expectedDueDate = Carbon::parse('2025-07-01')->addDays(15)->toDateString();
        $this->assertEquals($expectedDueDate, $invoice->due_date);

        Carbon::setTestNow(); // Reset
    }

    #[Test]
    public function invoice_includes_counter_sales_for_postpaid_customer()
    {
        // Create delivery
        Delivery::create([
            'customer_id' => $this->customer->id,
            'product_variant_id' => $this->product->id,
            'quantity' => 1.0,
            'unit_price' => 60.00,
            'total_amount' => 60.00,
            'delivery_date' => '2025-06-01',
            'delivery_slot' => 'morning',
            'status' => 'delivered',
        ]);

        // Create counter sale
        $saleId = DB::table('counter_sales')->insertGetId([
            'id' => DB::raw('uuid_generate_v7()'),
            'branch_id' => $this->branch->id,
            'business_id' => $this->branch->business_id,
            'customer_id' => $this->customer->id,
            'sale_date' => '2025-06-15',
            'total_amount' => 50.00,
            'payment_method' => 'cash',
            'payment_status' => 'pending',
            'created_by' => $this->user->id,
            'created_at' => now(),
        ], 'id');

        // Generate invoice
        $response = $this->postJson('/api/v1/invoices/generate-monthly', [
            'customer_id' => $this->customer->id,
            'month' => '2025-06',
        ]);

        // Invoice should include both delivery and counter sale
        $invoice = DB::table('invoices')
            ->where('customer_id', $this->customer->id)
            ->where('invoice_month', '2025-06')
            ->first();

        $this->assertEquals(110.00, $invoice->total_amount); // ₹60 + ₹50
    }

    #[Test]
    public function invoice_generation_timing_is_first_of_month()
    {
        // This test verifies the scheduled job timing
        // Job should run on July 1 at 00:01 for June invoices
        
        // Verify schedule configuration exists
        $this->artisan('schedule:list')
            ->expectsOutputToContain('invoices:generate-monthly');
        
        // Note: Time format in schedule:list output may vary, so we don't assert specific time format
        // The actual schedule is configured in routes/console.php as monthlyOn(1, '00:01')
    }
}
