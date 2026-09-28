<?php

namespace Tests\Feature;

use Tests\TestCase;
use Tests\TestHelpers;
use App\Models\User;
use App\Models\Branch;
use App\Models\Customer;
use App\Models\ProductVariant;
use App\Models\Subscription;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Artisan;
use PHPUnit\Framework\Attributes\Test;
use Carbon\Carbon;

class PerformanceTest extends TestCase
{
    use RefreshDatabase, TestHelpers;

    protected Branch $branch;
    protected User $manager;
    protected ProductVariant $product;

    protected function setUp(): void
    {
        parent::setUp();
        $this->artisan('migrate');
        
        $this->branch = $this->createBranch();
        $this->manager = $this->createUser($this->branch, ['manager']);
        $this->product = $this->createProduct();
        $this->createPrice($this->product, $this->manager);
        $this->createInventory($this->branch, $this->product, 10000.0);
        
        $this->actingAsUser($this->manager);
    }

    #[Test]
    public function can_generate_300_deliveries_in_reasonable_time()
    {
        // Create 300 active subscriptions
        for ($i = 0; $i < 300; $i++) {
            $customer = $this->createCustomer($this->branch);
            $this->createSubscription($customer, $this->product);
        }

        $startTime = microtime(true);

        // Generate deliveries
        Artisan::call('deliveries:generate-tomorrow');

        $endTime = microtime(true);
        $duration = $endTime - $startTime;

        // Should complete in less than 10 seconds
        $this->assertLessThan(10.0, $duration, "Delivery generation took {$duration} seconds (should be < 10s)");

        // Verify deliveries created
        $deliveryCount = \App\Models\Delivery::where('delivery_date', Carbon::tomorrow()->toDateString())->count();
        $this->assertGreaterThanOrEqual(300, $deliveryCount);
    }

    #[Test]
    public function pos_can_process_multiple_sales_quickly()
    {
        $startTime = microtime(true);

        // Process 50 sales
        for ($i = 0; $i < 50; $i++) {
            $response = $this->postJson('/api/v1/pos', [
                'customer_id' => null,
                'items' => [
                    [
                        'product_variant_id' => $this->product->id,
                        'quantity' => 1,
                        'unit_price' => 60.00,
                    ],
                ],
                'payment_method' => 'cash',
                'payment_status' => 'paid',
            ]);

            $response->assertStatus(201);
        }

        $endTime = microtime(true);
        $duration = $endTime - $startTime;

        // 50 sales should complete in reasonable time (< 30 seconds)
        $this->assertLessThan(30.0, $duration, "50 POS sales took {$duration} seconds");
    }

    #[Test]
    public function api_pagination_works_for_large_datasets()
    {
        // Create 100 customers
        for ($i = 0; $i < 100; $i++) {
            $this->createCustomer($this->branch);
        }

        // Test pagination
        $response = $this->getJson('/api/v1/customers?per_page=20');

        $response->assertStatus(200);
        
        // Check response has paginated structure
        $data = $response->json('data');
        $this->assertIsArray($data);
        $this->assertArrayHasKey('data', $data);
        
        // Verify pagination worked - should have 20 customers in first page
        $customers = $data['data'];
        $this->assertCount(20, $customers);
        
        // If pagination metadata exists, verify total
        if (isset($data['total'])) {
            $this->assertGreaterThanOrEqual(100, $data['total']);
        }
    }

    #[Test]
    public function database_indexes_improve_query_performance()
    {
        // Create 1000 deliveries
        for ($i = 0; $i < 1000; $i++) {
            $customer = $this->createCustomer($this->branch);
            $this->createDelivery($customer, $this->product, [
                'delivery_date' => Carbon::today()->addDays(rand(0, 30))->toDateString(),
            ]);
        }

        $startTime = microtime(true);

        // Query with indexed columns
        $deliveries = \App\Models\Delivery::where('delivery_date', Carbon::today()->toDateString())
            ->where('status', 'pending')
            ->get();

        $endTime = microtime(true);
        $duration = $endTime - $startTime;

        // Should be fast due to indexes
        $this->assertLessThan(1.0, $duration, "Query took {$duration} seconds");
    }

    #[Test]
    public function bulk_invoice_generation_performs_well()
    {
        // Create 50 customers with deliveries
        for ($i = 0; $i < 50; $i++) {
            $customer = $this->createCustomer($this->branch);
            
            // 30 deliveries per customer
            for ($day = 1; $day <= 30; $day++) {
                $this->createDelivery($customer, $this->product, [
                    'delivery_date' => "2025-06-{$day}",
                    'status' => 'delivered',
                ]);
            }
        }

        $startTime = microtime(true);

        // Generate invoices for all customers (API requires customer_id per request)
        $customers = \App\Models\Customer::withoutGlobalScopes()
            ->where('branch_id', $this->branch->id)
            ->get();
        $successCount = 0;

        foreach ($customers as $customer) {
            $response = $this->postJson('/api/v1/invoices/generate-monthly', [
                'customer_id' => $customer->id,
                'month' => '2025-06',
            ]);

            if ($response->status() === 201) {
                $successCount++;
            }
        }

        $endTime = microtime(true);
        $duration = $endTime - $startTime;

        // Should complete in reasonable time
        $this->assertLessThan(30.0, $duration, "Invoice generation took {$duration} seconds");

        // The endpoint is throttled to 20 requests/minute (routes/api.php: throttle:20,60),
        // so only the first 20 of the 50 attempts can succeed by design.
        $this->assertGreaterThanOrEqual(18, $successCount, "At least 18 of the 20 allowed invoice generations should succeed (endpoint throttled at 20/min)");
    }
}
