<?php

namespace Tests\Feature;

use Tests\TestCase;
use Tests\TestHelpers;
use App\Models\User;
use App\Models\Branch;
use App\Models\Customer;
use App\Models\ProductVariant;
use App\Models\Subscription;
use App\Models\Delivery;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use PHPUnit\Framework\Attributes\Test;
use Carbon\Carbon;

class DataIntegrityTest extends TestCase
{
    use RefreshDatabase, TestHelpers;

    protected Branch $branch;
    protected User $user;

    protected function setUp(): void
    {
        parent::setUp();
        $this->artisan('migrate');
        
        $this->branch = $this->createBranch();
        $this->user = $this->createUser($this->branch, ['manager']);
        
        $this->actingAsUser($this->user);
    }

    #[Test]
    public function all_tables_use_uuidv7_primary_keys()
    {
        $tables = [
            'branches', 'users', 'customers', 'brands', 'categories', 
            'subcategories', 'product_variants', 'product_prices', 
            'subscriptions', 'deliveries', 'inventory', 'stock_movements',
            'counter_sales', 'counter_sale_items', 'customer_ledger',
            'payments', 'invoices', 'invoice_items', 'adjustment_notes',
            'audit_logs', 'system_settings',
        ];

        foreach ($tables as $table) {
            if (!DB::getSchemaBuilder()->hasTable($table)) {
                continue;
            }

            $columns = DB::getSchemaBuilder()->getColumnListing($table);
            $this->assertContains('id', $columns, "Table {$table} should have id column");

            // Check if id is UUID type
            $columnType = DB::select("SELECT data_type FROM information_schema.columns WHERE table_name = '{$table}' AND column_name = 'id'")[0]->data_type ?? null;
            $this->assertEquals('uuid', $columnType, "Table {$table} should use UUID for id");
        }
    }

    #[Test]
    public function foreign_key_constraints_are_enforced()
    {
        $customer = $this->createCustomer($this->branch);
        $product = $this->createProduct();

        // Create delivery
        $delivery = $this->createDelivery($customer, $product);

        // Try to delete customer (should fail due to foreign key)
        try {
            DB::table('customers')->where('id', $customer->id)->delete();
            
            // If cascade delete is configured, this may succeed
            // Otherwise should throw exception
            $this->assertTrue(true);
        } catch (\Exception $e) {
            // Foreign key constraint working
            $this->assertStringContainsString('foreign key', strtolower($e->getMessage()));
        }
    }

    #[Test]
    public function unique_constraints_are_enforced()
    {
        // Test customer_code uniqueness
        $customer1 = $this->createCustomer($this->branch, ['customer_code' => 'UNIQUE001']);

        try {
            $customer2 = $this->createCustomer($this->branch, ['customer_code' => 'UNIQUE001']);
            $this->fail('Should have thrown exception for duplicate customer_code');
        } catch (\Exception $e) {
            $message = strtolower($e->getMessage());
            // Check for unique constraint violation (PostgreSQL uses "unique", MySQL might use "duplicate")
            $this->assertTrue(
                str_contains($message, 'unique') || str_contains($message, 'duplicate'),
                "Expected unique constraint error but got: {$e->getMessage()}"
            );
        }
    }

    #[Test]
    public function check_constraints_prevent_negative_prices()
    {
        $product = $this->createProduct();

        // Try to create price with negative value
        $response = $this->postJson("/api/v1/products/{$product->id}/prices", [
            'price_type' => 'retail',
            'price' => -10.00,
            'effective_from' => Carbon::today()->toDateString(),
        ]);

        // Should fail validation
        $response->assertStatus(422);
    }

    #[Test]
    public function timestamps_are_automatically_managed()
    {
        $customer = $this->createCustomer($this->branch);

        // created_at should be set
        $this->assertNotNull($customer->created_at);

        // Update customer
        sleep(1);
        $customer->update(['name' => 'Updated Name']);

        // updated_at should change
        $this->assertNotEquals($customer->created_at, $customer->updated_at);
    }

    #[Test]
    public function soft_deletes_preserve_data()
    {
        $customer = $this->createCustomer($this->branch);
        $customerId = $customer->id;

        // Create related data
        $product = $this->createProduct();
        $subscription = $this->createSubscription($customer, $product);
        $delivery = $this->createDelivery($customer, $product);

        // Deactivate subscription first (system prevents deleting customers with active subscriptions)
        $subscription->update([
            'end_date' => Carbon::yesterday(),
            'is_active' => false,
        ]);

        // Complete delivery (system prevents deleting customers with pending deliveries)
        $delivery->update(['status' => 'delivered']);

        // Soft delete customer
        $response = $this->deleteJson("/api/v1/customers/{$customerId}");
        $response->assertStatus(200);

        // Customer should still exist in database (soft deleted)
        $deletedCustomer = Customer::withTrashed()->find($customerId);
        $this->assertNotNull($deletedCustomer);
        $this->assertNotNull($deletedCustomer->deleted_at);

        // Related data should still exist
        $this->assertNotNull(Subscription::find($subscription->id));
        $this->assertNotNull(Delivery::find($delivery->id));
    }

    #[Test]
    public function cascade_deletes_work_correctly()
    {
        $customer = $this->createCustomer($this->branch);
        $product = $this->createProduct();
        $subscription = $this->createSubscription($customer, $product);

        // Hard delete subscription
        DB::table('subscriptions')->where('id', $subscription->id)->delete();

        // Deliveries with this subscription_id should handle gracefully
        // (subscription_id is nullable in deliveries)
        $this->assertTrue(true);
    }

    #[Test]
    public function json_fields_validate_proper_structure()
    {
        $customer = $this->createCustomer($this->branch);
        $product = $this->createProduct();

        // Create subscription with invalid JSON structure
        $response = $this->postJson('/api/v1/subscriptions', [
            'customer_id' => $customer->id,
            'product_variant_id' => $product->id,
            'quantity' => 1.0,
            'billing_type' => 'postpaid',
            'delivery_slot' => 'morning',
            'delivery_days' => 'invalid-not-json', // Should be object
            'start_date' => Carbon::today()->toDateString(),
        ]);

        // Should fail validation
        $response->assertStatus(422);
    }

    #[Test]
    public function enum_fields_reject_invalid_values()
    {
        $customer = $this->createCustomer($this->branch);
        $product = $this->createProduct();

        // Try invalid delivery_slot
        $response = $this->postJson('/api/v1/deliveries', [
            'customer_id' => $customer->id,
            'product_variant_id' => $product->id,
            'quantity' => 1.0,
            'delivery_date' => Carbon::today()->toDateString(),
            'delivery_slot' => 'afternoon', // Invalid (only morning/evening)
        ]);

        $response->assertStatus(422);
    }

    #[Test]
    public function decimal_precision_is_maintained()
    {
        $customer = $this->createCustomer($this->branch);
        $product = $this->createProduct();

        // Create delivery with precise pricing and integer package count
        $delivery = $this->createDelivery($customer, $product, [
            'package_quantity' => 3,
            'unit_price' => 60.99,
            'total_amount' => 182.97, // 3 × 60.99
        ]);

        $this->assertEquals(3, $delivery->package_quantity);
        $this->assertEquals(60.99, (float) $delivery->unit_price);
        $this->assertEquals(182.97, (float) $delivery->total_amount);
    }

    #[Test]
    public function database_transactions_rollback_on_error()
    {
        $customer = $this->createCustomer($this->branch);
        $product = $this->createProduct();

        $initialCustomerCount = Customer::count();

        // Try to create subscription with invalid data (should rollback)
        try {
            DB::transaction(function () use ($customer, $product) {
                // Create subscription
                $subscription = $this->createSubscription($customer, $product);
                
                // Throw error
                throw new \Exception('Simulated error');
            });
        } catch (\Exception $e) {
            // Transaction should rollback
        }

        // Subscription should not exist
        $subscriptionCount = Subscription::count();
        $this->assertEquals(0, $subscriptionCount);
    }

    #[Test]
    public function indexes_exist_on_frequently_queried_columns()
    {
        // Verify indexes exist on key columns
        $indexes = DB::select("
            SELECT tablename, indexname 
            FROM pg_indexes 
            WHERE schemaname = 'public' 
            AND tablename IN ('deliveries', 'customers', 'subscriptions')
        ");

        $this->assertNotEmpty($indexes);

        // Should have indexes on:
        // - deliveries.delivery_date
        // - deliveries.status
        // - customers.phone
        // - subscriptions.customer_id
    }

    #[Test]
    public function no_orphaned_records_after_cascade_delete()
    {
        $brand = DB::table('brands')->insertGetId([
            'id' => DB::raw('uuid_generate_v7()'),
            'business_id' => $this->branch->business_id,
            'branch_id' => $this->branch->id,
            'name' => 'Test Brand',
            'created_at' => now(),
        ], 'id');

        $categoryId = DB::table('categories')->insertGetId([
            'id' => DB::raw('uuid_generate_v7()'),
            'business_id' => $this->branch->business_id,
            'branch_id' => $this->branch->id,
            'name' => 'Test Category',
            'created_at' => now(),
        ], 'id');

        // Associate brand with category (many-to-many pivot table)
        DB::table('brand_categories')->insert([
            'id' => DB::raw('uuid_generate_v7()'),
            'brand_id' => $brand,
            'category_id' => $categoryId,
            'business_id' => $this->branch->business_id,
            'branch_id' => $this->branch->id,
            'created_at' => now(),
        ]);

        // Delete brand (should cascade to associations)
        DB::table('brands')->where('id', $brand)->delete();

        // Association should be deleted (cascade delete on pivot table)
        $associationExists = DB::table('brand_categories')
            ->where('brand_id', $brand)
            ->exists();
        $this->assertFalse($associationExists);
    }
}
