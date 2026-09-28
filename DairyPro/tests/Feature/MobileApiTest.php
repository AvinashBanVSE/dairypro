<?php

namespace Tests\Feature;

use Tests\TestCase;
use App\Models\User;
use App\Models\Branch;
use App\Models\UserRole;
use App\Models\Customer;
use App\Models\Brand;
use App\Models\Category;
use App\Models\Subcategory;
use App\Models\ProductVariant;
use App\Models\ProductPrice;
use App\Models\Subscription;
use App\Models\Delivery;
use Illuminate\Foundation\Testing\RefreshDatabase;

class MobileApiTest extends TestCase
{
    use RefreshDatabase;

    protected $branch;
    protected $deliveryStaff;
    protected $customer;
    protected $product;
    protected $token;

    protected function setUp(): void
    {
        parent::setUp();
        $this->artisan('migrate');

        $this->branch = Branch::create([
            'name' => 'Main Branch',
            'code' => 'MB001',
        ]);

        $this->deliveryStaff = User::create([
            'branch_id' => $this->branch->id,
            'name' => 'Delivery Staff',
            'phone' => '9876543210',
            'password' => bcrypt('password'),
            'is_active' => true,
        ]);

        UserRole::create(['user_id' => $this->deliveryStaff->id, 'role' => 'delivery_staff']);

        $this->token = $this->deliveryStaff->createToken('mobile-token')->plainTextToken;

        $this->customer = Customer::create([
            'branch_id' => $this->branch->id,
            'customer_code' => 'CUST001',
            'name' => 'Test Customer',
            'phone' => '9876543220',
            'address' => '123 Main Street',
            'customer_type' => 'retail',
            'is_active' => true,
        ]);

        $brand = Brand::create(['name' => 'Amul']);
        $category = Category::create(['brand_id' => $brand->id, 'name' => 'Milk']);
        $subcategory = Subcategory::create(['category_id' => $category->id, 'name' => 'Cow Milk']);
        
        $this->product = ProductVariant::create([
            'subcategory_id' => $subcategory->id,
            'sku' => 'AMUL-COW-1L',
            'name' => '1 Liter Pouch',
            'unit' => 'liter',
            'quantity_per_unit' => 1.0,
            'is_active' => true,
        ]);

        ProductPrice::create([
            'product_variant_id' => $this->product->id,
            'price_type' => 'retail',
            'price' => 60.00,
            'effective_from' => '2025-06-01',
            'created_by' => $this->deliveryStaff->id,
        ]);
    }

    #[Test]
    public function assigned_deliveries_includes_payment_status_without_amounts()
    {
        // Clarification #1: Payment visibility for delivery staff
        
        $subscription = Subscription::create([
            'customer_id' => $this->customer->id,
            'product_variant_id' => $this->product->id,
            'quantity' => 1.0,
            'billing_type' => 'prepaid',
            'delivery_slot' => 'morning',
            'delivery_days' => ['mon' => true, 'tue' => true, 'wed' => true, 'thu' => true, 'fri' => true, 'sat' => true, 'sun' => false],
            'start_date' => now()->toDateString(),
            'is_active' => true,
        ]);

        $delivery = Delivery::create([
            'subscription_id' => $subscription->id,
            'customer_id' => $this->customer->id,
            'product_variant_id' => $this->product->id,
            'quantity' => 1.0,
            'unit_price' => 60.00,
            'total_amount' => 60.00,
            'delivery_date' => now()->toDateString(),
            'delivery_slot' => 'morning',
            'status' => 'assigned',
            'assigned_to' => $this->deliveryStaff->id,
        ]);

        $response = $this->withHeaders([
            'Authorization' => 'Bearer ' . $this->token,
        ])->getJson('/api/v1/mobile/deliveries/assigned');

        $response->assertStatus(200);
        
        $deliveryData = $response->json('data.0');
        
        // Should have payment_status
        $this->assertArrayHasKey('payment_status', $deliveryData);
        $this->assertEquals('Prepaid', $deliveryData['payment_status']);
        
        // Should NOT expose amounts or balances
        $this->assertArrayNotHasKey('customer_balance', $deliveryData);
    }

    #[Test]
    public function update_status_accepts_partial_delivered_quantity()
    {
        // Clarification #8: Partial delivery support
        
        $delivery = Delivery::create([
            'customer_id' => $this->customer->id,
            'product_variant_id' => $this->product->id,
            'quantity' => 2.0, // Ordered 2L
            'unit_price' => 60.00,
            'total_amount' => 120.00,
            'delivery_date' => now()->toDateString(),
            'delivery_slot' => 'morning',
            'status' => 'assigned',
            'assigned_to' => $this->deliveryStaff->id,
        ]);

        $response = $this->withHeaders([
            'Authorization' => 'Bearer ' . $this->token,
        ])->putJson("/api/v1/mobile/deliveries/{$delivery->id}/update-status", [
            'status' => 'delivered',
            'delivered_quantity' => 1.0, // Only delivered 1L
            'gps_latitude' => 28.6139,
            'gps_longitude' => 77.2090,
            'delivery_note' => 'Customer only needed 1L',
        ]);

        $response->assertStatus(200);
        
        $delivery->refresh();
        $this->assertEquals(1.0, $delivery->delivered_quantity);
        $this->assertEquals('delivered', $delivery->status);
        $this->assertTrue($delivery->gps_captured);
    }

    #[Test]
    public function update_status_accepts_null_gps()
    {
        // Clarification #9: GPS nullable with timeout
        
        $delivery = Delivery::create([
            'customer_id' => $this->customer->id,
            'product_variant_id' => $this->product->id,
            'quantity' => 1.0,
            'unit_price' => 60.00,
            'total_amount' => 60.00,
            'delivery_date' => now()->toDateString(),
            'delivery_slot' => 'morning',
            'status' => 'assigned',
            'assigned_to' => $this->deliveryStaff->id,
        ]);

        $response = $this->withHeaders([
            'Authorization' => 'Bearer ' . $this->token,
        ])->putJson("/api/v1/mobile/deliveries/{$delivery->id}/update-status", [
            'status' => 'delivered',
            'gps_latitude' => null, // Timeout scenario
            'gps_longitude' => null,
            'delivery_note' => 'GPS signal not available',
        ]);

        $response->assertStatus(200);
        
        $delivery->refresh();
        $this->assertNull($delivery->gps_latitude);
        $this->assertNull($delivery->gps_longitude);
        $this->assertFalse($delivery->gps_captured);
        $this->assertEquals('delivered', $delivery->status);
    }

    #[Test]
    public function batch_sync_processes_multiple_updates()
    {
        $delivery1 = Delivery::create([
            'customer_id' => $this->customer->id,
            'product_variant_id' => $this->product->id,
            'quantity' => 1.0,
            'unit_price' => 60.00,
            'total_amount' => 60.00,
            'delivery_date' => now()->toDateString(),
            'delivery_slot' => 'morning',
            'status' => 'assigned',
            'assigned_to' => $this->deliveryStaff->id,
        ]);

        $delivery2 = Delivery::create([
            'customer_id' => $this->customer->id,
            'product_variant_id' => $this->product->id,
            'quantity' => 1.0,
            'unit_price' => 60.00,
            'total_amount' => 60.00,
            'delivery_date' => now()->toDateString(),
            'delivery_slot' => 'morning',
            'status' => 'assigned',
            'assigned_to' => $this->deliveryStaff->id,
        ]);

        $response = $this->withHeaders([
            'Authorization' => 'Bearer ' . $this->token,
        ])->postJson('/api/v1/mobile/deliveries/sync-batch', [
            'updates' => [
                [
                    'delivery_id' => $delivery1->id,
                    'status' => 'delivered',
                    'gps_latitude' => 28.6139,
                    'gps_longitude' => 77.2090,
                ],
                [
                    'delivery_id' => $delivery2->id,
                    'status' => 'failed',
                    'delivery_note' => 'Customer not home',
                ],
            ],
        ]);

        $response->assertStatus(200);
        
        $results = $response->json('data');
        $this->assertEquals(2, $results['success']);
        $this->assertEquals(0, $results['failed']);

        $delivery1->refresh();
        $delivery2->refresh();
        
        $this->assertEquals('delivered', $delivery1->status);
        $this->assertEquals('failed', $delivery2->status);
    }

    #[Test]
    public function staff_only_sees_their_assigned_deliveries()
    {
        $otherStaff = User::create([
            'branch_id' => $this->branch->id,
            'name' => 'Other Staff',
            'phone' => '9876543211',
            'password' => bcrypt('password'),
            'is_active' => true,
        ]);
        UserRole::create(['user_id' => $otherStaff->id, 'role' => 'delivery_staff']);

        // Delivery assigned to current staff
        $myDelivery = Delivery::create([
            'customer_id' => $this->customer->id,
            'product_variant_id' => $this->product->id,
            'quantity' => 1.0,
            'unit_price' => 60.00,
            'total_amount' => 60.00,
            'delivery_date' => now()->toDateString(),
            'delivery_slot' => 'morning',
            'status' => 'assigned',
            'assigned_to' => $this->deliveryStaff->id,
        ]);

        // Delivery assigned to other staff
        $otherDelivery = Delivery::create([
            'customer_id' => $this->customer->id,
            'product_variant_id' => $this->product->id,
            'quantity' => 1.0,
            'unit_price' => 60.00,
            'total_amount' => 60.00,
            'delivery_date' => now()->toDateString(),
            'delivery_slot' => 'morning',
            'status' => 'assigned',
            'assigned_to' => $otherStaff->id,
        ]);

        $response = $this->withHeaders([
            'Authorization' => 'Bearer ' . $this->token,
        ])->getJson('/api/v1/mobile/deliveries/assigned');

        $response->assertStatus(200);
        
        $deliveries = $response->json('data');
        $this->assertCount(1, $deliveries);
        $this->assertEquals($myDelivery->id, $deliveries[0]['id']);
    }
}
