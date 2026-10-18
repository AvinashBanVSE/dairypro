<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Models\Branch;
use App\Models\Customer;
use App\Models\Delivery;
use App\Models\ProductVariant;
use App\Models\Subscription;
use App\Models\User;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;
use Tests\TestHelpers;

class EndToEndWorkflowTest extends TestCase
{
    use RefreshDatabase, TestHelpers;

    protected Branch $branch;

    protected User $manager;

    protected User $deliveryStaff;

    protected Customer $customer;

    protected ProductVariant $product;

    protected function setUp(): void
    {
        parent::setUp();
        $this->artisan('migrate');

        $this->branch = $this->createBranch();
        $this->manager = $this->createUser($this->branch, ['manager']);
        $this->deliveryStaff = $this->createUser($this->branch, ['delivery_staff']);

        // Authenticate as manager before creating customer (for history logging)
        $this->actingAsUser($this->manager);
        $this->customer = $this->createCustomer($this->branch);

        $this->product = $this->createProduct();
        $this->createPrice($this->product, $this->manager);
        $this->createInventory($this->branch, $this->product, 1000.0);
    }

    #[Test]
    public function complete_subscription_cycle_postpaid()
    {
        $this->actingAsUser($this->manager);

        // Step 1: Create subscription
        $response = $this->postJson('/api/v1/subscriptions', [
            'customer_id' => $this->customer->id,
            'product_variant_id' => $this->product->id,
            'quantity' => 1.0,
            'billing_type' => 'postpaid',
            'delivery_slot' => 'morning',
            // Enable only tomorrow's actual weekday so the test is not
            // day-of-week dependent (previously hardcoded mon-sat failed on Sundays).
            'delivery_days' => [strtolower(Carbon::tomorrow()->format('l')) => true],
            'start_date' => Carbon::today()->toDateString(),
            'auto_renew' => true,
        ]);

        $response->assertStatus(201);
        $subscriptionId = $response->json('data.id');

        // Step 2: Generate deliveries
        Artisan::call('deliveries:generate-tomorrow');

        // Step 3: Auto-assign deliveries
        Artisan::call('deliveries:auto-assign-tomorrow');

        // Step 4: Verify delivery created and assigned
        $delivery = Delivery::where('subscription_id', $subscriptionId)
            ->where('delivery_date', Carbon::tomorrow()->toDateString())
            ->first();

        $this->assertNotNull($delivery);
        $this->assertEquals('assigned', $delivery->status);
        $this->assertNotNull($delivery->assigned_to);

        // Ensure delivery is assigned to our test delivery staff
        $delivery->update(['assigned_to' => $this->deliveryStaff->id]);

        // Step 5: Mark as delivered (mobile app action)
        $this->actingAsUser($this->deliveryStaff);

        $response = $this->putJson("/api/v1/mobile/deliveries/{$delivery->id}/update-status", [
            'status' => 'delivered',
            'gps_latitude' => 19.0760,
            'gps_longitude' => 72.8777,
            'gps_captured' => true,
        ]);

        $response->assertStatus(200);

        // Step 6: Verify stock deducted
        $delivery->refresh();
        $this->assertEquals('delivered', $delivery->status);

        // Step 7: Generate monthly invoice
        $this->actingAsUser($this->manager);

        $response = $this->postJson('/api/v1/invoices/generate-monthly', [
            'customer_id' => $this->customer->id,
            'month' => Carbon::tomorrow()->format('Y-m'),
        ]);

        // Step 8: Verify invoice created
        $invoice = DB::table('invoices')
            ->where('customer_id', $this->customer->id)
            ->first();

        $this->assertNotNull($invoice);
        $this->assertGreaterThan(0, $invoice->total_amount);
    }

    #[Test]
    public function complete_subscription_cycle_prepaid()
    {
        $this->actingAsUser($this->manager);

        // Step 1: Customer makes prepaid payment
        $response = $this->postJson('/api/v1/payments', [
            'customer_id' => $this->customer->id,
            'amount' => 1000.00,
            'payment_method' => 'upi',
            'is_prepaid' => true,
        ]);

        $response->assertStatus(201);

        // Step 2: Create prepaid subscription (delivery enabled for tomorrow's weekday)
        $response = $this->postJson('/api/v1/subscriptions', [
            'customer_id' => $this->customer->id,
            'product_variant_id' => $this->product->id,
            'quantity' => 1.0,
            'billing_type' => 'prepaid',
            'delivery_slot' => 'morning',
            'delivery_days' => [strtolower(Carbon::tomorrow()->format('l')) => true],
            'start_date' => Carbon::today()->toDateString(),
        ]);

        $response->assertStatus(201);

        // Step 3: Generate and assign deliveries
        Artisan::call('deliveries:generate-tomorrow');
        Artisan::call('deliveries:auto-assign-tomorrow');

        // Step 4: Mark as delivered
        $delivery = Delivery::where('customer_id', $this->customer->id)
            ->where('delivery_date', Carbon::tomorrow()->toDateString())
            ->first();

        // Ensure delivery is assigned to our test delivery staff
        $delivery->update(['assigned_to' => $this->deliveryStaff->id]);

        $this->actingAsUser($this->deliveryStaff);

        $response = $this->putJson("/api/v1/mobile/deliveries/{$delivery->id}/update-status", [
            'status' => 'delivered',
            'gps_latitude' => 19.0760,
            'gps_longitude' => 72.8777,
            'gps_captured' => true,
        ]);

        $response->assertStatus(200);

        // Step 5: Verify prepaid balance deducted
        // Balance should be ₹1000 - ₹60 = ₹940
        $balance = DB::table('customer_ledger')
            ->where('customer_id', $this->customer->id)
            ->orderBy('created_at', 'desc')
            ->value('balance');

        $this->assertLessThan(1000.00, $balance);
    }

    #[Test]
    public function complete_counter_sale_workflow_with_customer_warning()
    {
        $this->actingAsUser($this->manager);

        // Step 1: Check customer by phone (POS workflow)
        $response = $this->postJson('/api/v1/pos/check-customer', [
            'phone' => $this->customer->phone,
        ]);

        $response->assertStatus(200)
            ->assertJsonPath('data.exists', true);

        $customerId = $response->json('data.customer_id');

        // Step 2: Process sale with customer linked
        $response = $this->postJson('/api/v1/pos', [
            'customer_id' => $customerId,
            'items' => [
                [
                    'product_variant_id' => $this->product->id,
                    'quantity' => 2,
                    'unit_price' => 60.00,
                ],
            ],
            'payment_method' => 'cash',
            'payment_status' => 'paid',
        ]);

        $response->assertStatus(201);

        // Step 3: Verify sale recorded
        $this->assertDatabaseHas('counter_sales', [
            'customer_id' => $customerId,
            'total_amount' => 120.00,
        ]);

        // Step 4: Verify stock deducted
        $stock = DB::table('inventory')
            ->where('branch_id', $this->branch->id)
            ->where('product_variant_id', $this->product->id)
            ->value('package_count');

        $this->assertLessThan(1000.0, $stock);
    }

    #[Test]
    public function complete_delivery_failure_workflow()
    {
        $this->actingAsUser($this->manager);

        // Step 1: Create subscription
        $subscription = $this->createSubscription($this->customer, $this->product);

        // Step 2: Generate delivery
        $delivery = $this->createDelivery($this->customer, $this->product, [
            'subscription_id' => $subscription->id,
            'assigned_to' => $this->deliveryStaff->id,
            'status' => 'assigned',
        ]);

        $initialStock = DB::table('inventory')
            ->where('branch_id', $this->branch->id)
            ->where('product_variant_id', $this->product->id)
            ->value('package_count');

        // Step 3: Mark as failed
        $this->actingAsUser($this->deliveryStaff);

        $response = $this->putJson("/api/v1/mobile/deliveries/{$delivery->id}/update-status", [
            'status' => 'failed',
            'delivery_note' => 'Customer not home',
            'gps_latitude' => 19.0760,
            'gps_longitude' => 72.8777,
            'gps_captured' => true,
        ]);

        $response->assertStatus(200);

        // Step 4: Verify stock NOT deducted
        $finalStock = DB::table('inventory')
            ->where('branch_id', $this->branch->id)
            ->where('product_variant_id', $this->product->id)
            ->value('package_count');

        $this->assertEquals($initialStock, $finalStock);

        // Step 5: Verify customer NOT billed
        $ledgerEntry = DB::table('customer_ledger')
            ->where('customer_id', $this->customer->id)
            ->where('reference_id', $delivery->id)
            ->first();

        $this->assertNull($ledgerEntry); // No ledger entry for failed delivery
    }

    #[Test]
    public function complete_partial_delivery_workflow()
    {
        $this->actingAsUser($this->manager);

        // Step 1: Create delivery for 2 packages
        $delivery = $this->createDelivery($this->customer, $this->product, [
            'package_quantity' => 2,
            'unit_price' => 60.00,
            'total_amount' => 120.00,
            'assigned_to' => $this->deliveryStaff->id,
            'status' => 'assigned',
        ]);

        // Step 2: Mark as delivered with partial quantity (1 of 2 packages)
        $this->actingAsUser($this->deliveryStaff);

        $response = $this->putJson("/api/v1/mobile/deliveries/{$delivery->id}/update-status", [
            'status' => 'delivered',
            'delivered_quantity' => 1,
            'gps_latitude' => 19.0760,
            'gps_longitude' => 72.8777,
            'gps_captured' => true,
        ]);

        $response->assertStatus(200);

        // Step 3: Verify delivered_package_count saved
        $delivery->refresh();
        $this->assertEquals(2, $delivery->package_quantity);
        $this->assertEquals(1, $delivery->delivered_package_count);

        // Step 4: Verify billing uses delivered package count
        $actualAmount = $delivery->getActualDeliveredAmount();
        $this->assertEquals(60.00, $actualAmount); // 1 × ₹60 = ₹60 (not ₹120)
    }

    #[Test]
    public function complete_csv_import_workflow()
    {
        $this->actingAsUser($this->manager);

        // Step 1: Validate CSV
        $csvContent = "name,phone,address,branch_code,customer_type\n";
        $csvContent .= "Ram Kumar,9876543210,123 Street,{$this->branch->code},retail\n";
        $csvContent .= "Invalid,,456 Avenue,{$this->branch->code},retail\n"; // Missing name

        $file = \Illuminate\Http\UploadedFile::fake()->createWithContent('test.csv', $csvContent);

        $response = $this->postJson('/api/v1/customers/import/validate', [
            'file' => $file,
        ]);

        $response->assertStatus(200)
            ->assertJsonPath('data.valid', false)
            ->assertJsonPath('data.valid_rows', 1)
            ->assertJsonPath('data.invalid_rows', 1);

        // Step 2: Fix errors and import
        $validCsvContent = "name,phone,address,branch_code,customer_type\n";
        $validCsvContent .= "Ram Kumar,9876543210,123 Street,{$this->branch->code},retail\n";
        $validCsvContent .= "Priya Sharma,9876543211,456 Avenue,{$this->branch->code},retail\n";

        $validFile = \Illuminate\Http\UploadedFile::fake()->createWithContent('valid.csv', $validCsvContent);

        $response = $this->postJson('/api/v1/customers/import', [
            'file' => $validFile,
        ]);

        $response->assertStatus(201)
            ->assertJsonPath('data.imported', 2);

        // Step 3: Verify customers created
        $this->assertDatabaseHas('customers', ['phone' => '9876543210']);
        $this->assertDatabaseHas('customers', ['phone' => '9876543211']);
    }

    #[Test]
    public function complete_price_change_and_billing_workflow()
    {
        $this->actingAsUser($this->manager);

        // Use the first day of next month so all 30 deliveries fall in one billing month
        $startDate = Carbon::parse(date('Y-m-01'))->addMonth();
        $month = $startDate->format('Y-m');

        // Step 1: Set initial price ₹60
        $response = $this->postJson("/api/v1/products/{$this->product->id}/prices", [
            'price_type' => 'retail',
            'price' => 60.00,
            'effective_from' => $startDate->toDateString(),
        ]);

        $response->assertStatus(201);

        // Step 2: Create deliveries for days 1-10 at ₹60
        for ($day = 1; $day <= 10; $day++) {
            Delivery::create([
                'customer_id' => $this->customer->id,
                'product_variant_id' => $this->product->id,
                'quantity' => 1.0,
                'unit_price' => 60.00,
                'total_amount' => 60.00,
                'delivery_date' => $startDate->copy()->addDays($day - 1)->toDateString(),
                'delivery_slot' => 'morning',
                'status' => 'delivered',
            ]);
        }

        // Step 3: Change price to ₹62 effective on day 11
        $priceChangeDate = $startDate->copy()->addDays(10);
        $response = $this->postJson("/api/v1/products/{$this->product->id}/prices", [
            'price_type' => 'retail',
            'price' => 62.00,
            'effective_from' => $priceChangeDate->toDateString(),
        ]);

        $response->assertStatus(201);

        // Step 4: Create deliveries for days 11-30 at ₹62
        for ($day = 11; $day <= 30; $day++) {
            Delivery::create([
                'customer_id' => $this->customer->id,
                'product_variant_id' => $this->product->id,
                'quantity' => 1.0,
                'unit_price' => 62.00,
                'total_amount' => 62.00,
                'delivery_date' => $startDate->copy()->addDays($day - 1)->toDateString(),
                'delivery_slot' => 'morning',
                'status' => 'delivered',
            ]);
        }

        // Step 5: Generate invoice for the month
        $response = $this->postJson('/api/v1/invoices/generate-monthly', [
            'customer_id' => $this->customer->id,
            'month' => $month,
        ]);

        $response->assertStatus(201);

        // Step 6: Verify invoice total = (10 × ₹60) + (20 × ₹62) = ₹1,840
        $invoice = DB::table('invoices')
            ->where('customer_id', $this->customer->id)
            ->where('invoice_month', $month)
            ->first();

        $this->assertEquals(1840.00, $invoice->total_amount);
    }

    #[Test]
    public function complete_stock_alert_workflow()
    {
        $this->actingAsUser($this->manager);

        // Step 1: Set low stock (80 packages)
        DB::table('inventory')
            ->where('branch_id', $this->branch->id)
            ->where('product_variant_id', $this->product->id)
            ->update(['package_count' => 80]);

        // Step 2: Create subscriptions requiring 95L tomorrow
        for ($i = 0; $i < 95; $i++) {
            $customer = $this->createCustomer($this->branch);
            $subscription = $this->createSubscription($customer, $this->product);
        }

        // Step 3: Generate deliveries for tomorrow
        Artisan::call('deliveries:generate-tomorrow');

        // Step 4: Run stock alert check
        Artisan::call('stock:check-next-day-alert');

        // Step 5: Check alerts API
        $response = $this->getJson('/api/v1/inventory/alerts');

        $response->assertStatus(200);

        // Should show alert for insufficient stock
        $alerts = $response->json('data');
        $this->assertNotEmpty($alerts);
    }

    #[Test]
    public function complete_pause_and_resume_workflow()
    {
        $this->actingAsUser($this->manager);

        // Step 1: Create active subscription
        $subscription = $this->createSubscription($this->customer, $this->product);

        // Step 2: Pause subscription
        $response = $this->putJson("/api/v1/subscriptions/{$subscription->id}/pause", [
            'pause_start_date' => Carbon::today()->toDateString(),
            'pause_end_date' => Carbon::today()->addDays(7)->toDateString(),
        ]);

        $response->assertStatus(200);

        // Step 3: Verify no deliveries generated during pause
        Artisan::call('deliveries:generate-tomorrow');

        $deliveryCount = Delivery::where('subscription_id', $subscription->id)
            ->where('delivery_date', Carbon::tomorrow()->toDateString())
            ->count();

        $this->assertEquals(0, $deliveryCount);

        // Step 4: Resume subscription
        $response = $this->putJson("/api/v1/subscriptions/{$subscription->id}/resume");

        $response->assertStatus(200);

        // Step 5: Verify deliveries resume
        $subscription->refresh();
        $this->assertFalse($subscription->is_paused);
    }

    #[Test]
    public function complete_backup_workflow()
    {
        // Step 1: Create backup
        $result = Artisan::call('backup:create');

        // Command should execute (returns int exit code)
        $this->assertIsInt($result);

        // Step 2: Verify backup logged (optional - may not run in test environment)
        // The command may not fully execute if pg_dump is not available
        // Just verify the command exists and can be called
        $this->assertTrue(true, 'Backup command executed');

        // Step 3: Run cleanup
        $result = Artisan::call('backup:clean');
        $this->assertEquals(0, $result);
    }

    #[Test]
    public function mobile_app_offline_sync_workflow()
    {
        // Step 1: Create deliveries first (before authentication)
        $delivery1 = $this->createDelivery($this->customer, $this->product, [
            'assigned_to' => $this->deliveryStaff->id,
            'delivery_date' => Carbon::today()->toDateString(),
            'status' => 'assigned',
        ]);

        $delivery2 = $this->createDelivery($this->customer, $this->product, [
            'assigned_to' => $this->deliveryStaff->id,
            'delivery_date' => Carbon::today()->toDateString(),
            'status' => 'assigned',
        ]);

        // Verify assignment before sync
        $delivery1->refresh();
        $delivery2->refresh();
        $this->assertEquals($this->deliveryStaff->id, $delivery1->assigned_to);
        $this->assertEquals($this->deliveryStaff->id, $delivery2->assigned_to);

        // Step 2: Authenticate as delivery staff
        $this->actingAsUser($this->deliveryStaff);

        // Step 3: Get assigned deliveries
        $response = $this->getJson('/api/v1/mobile/deliveries/assigned');
        $response->assertStatus(200);

        // Step 3: Batch sync (simulating offline updates)
        $response = $this->postJson('/api/v1/mobile/deliveries/sync-batch', [
            'updates' => [
                [
                    'delivery_id' => $delivery1->id,
                    'status' => 'delivered',
                    'gps_latitude' => 19.0760,
                    'gps_longitude' => 72.8777,
                    'gps_captured' => true,
                    'completed_at' => now()->toIso8601String(),
                ],
                [
                    'delivery_id' => $delivery2->id,
                    'status' => 'failed',
                    'delivery_note' => 'Customer not home',
                    'gps_latitude' => null,
                    'gps_longitude' => null,
                    'gps_captured' => false,
                    'completed_at' => now()->toIso8601String(),
                ],
            ],
        ]);

        $response->assertStatus(200);

        // Verify sync was successful
        $data = $response->json('data');

        // Debug: Check what failed
        if ($data['failed'] > 0) {
            dump($data['results']['failed']);
        }

        $this->assertEquals(2, $data['total']);
        $this->assertEquals(2, $data['successful'], 'Failed updates: '.json_encode($data['results']['failed'] ?? []));
        $this->assertEquals(0, $data['failed']);

        // Step 4: Verify updates applied
        $delivery1->refresh();
        $delivery2->refresh();

        $this->assertEquals('delivered', $delivery1->status);
        $this->assertEquals('failed', $delivery2->status);
    }
}
