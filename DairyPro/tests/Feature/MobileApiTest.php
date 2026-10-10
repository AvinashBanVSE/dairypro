<?php

namespace Tests\Feature;

use Tests\TestCase;
use Tests\TestHelpers;
use App\Models\User;
use App\Models\Branch;
use App\Models\Customer;
use App\Models\ProductVariant;
use App\Models\Delivery;
use Illuminate\Support\Facades\Auth;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\Test;

class MobileApiTest extends TestCase
{
    use RefreshDatabase, TestHelpers;

    protected $branch;
    protected $deliveryStaff;
    protected $customer;
    protected $product;
    protected $token;

    protected function setUp(): void
    {
        parent::setUp();
        $this->artisan('migrate');

        $this->branch = $this->createBranch();
        $this->deliveryStaff = $this->createUser($this->branch, ['delivery_staff'], [
            'phone' => '9876543210',
        ]);
        $this->token = $this->deliveryStaff->createToken('mobile-token')->plainTextToken;

        // Keep the test guard in sync with the token user so createCustomer()
        // does not spin up a temp history user (which would desync Auth from the token).
        Auth::setUser($this->deliveryStaff);

        $this->customer = $this->createCustomer($this->branch);
        $this->product = $this->createProduct();
        $this->createPrice($this->product, $this->deliveryStaff);
        $this->createInventory($this->branch, $this->product, 1000.0);

        // Mobile app sends business/branch context headers
        $this->withHeader('X-Business-Context', $this->branch->business_id);
        $this->withHeader('X-Branch-Context', $this->branch->id);
    }

    #[Test]
    public function assigned_deliveries_includes_payment_status_without_amounts()
    {
        // Clarification #1: Payment visibility for delivery staff

        $subscription = $this->createSubscription($this->customer, $this->product, [
            'billing_type' => 'prepaid',
            'delivery_slot' => 'morning',
            'is_active' => true,
        ]);

        $delivery = $this->createDelivery($this->customer, $this->product, [
            'subscription_id' => $subscription->id,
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

        $deliveries = $response->json('data');
        $this->assertCount(1, $deliveries);
        $deliveryData = $deliveries[0];

        // Should have payment_status and flattened customer/product fields
        $this->assertArrayHasKey('payment_status', $deliveryData);
        $this->assertEquals('Prepaid', $deliveryData['payment_status']);
        $this->assertEquals($this->customer->name, $deliveryData['customer_name']);
        $this->assertEquals($this->product->name, $deliveryData['product_name']);

        // Should NOT expose amounts or balances beyond the delivery total
        $this->assertArrayNotHasKey('customer_balance', $deliveryData);
    }

    #[Test]
    public function update_status_accepts_partial_delivered_quantity()
    {
        // Clarification #8: Partial delivery support

        $delivery = $this->createDelivery($this->customer, $this->product, [
            'package_quantity' => 2, // Ordered 2 packages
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
            'delivered_quantity' => 1, // Only delivered 1 of 2 packages
            'gps_latitude' => 28.6139,
            'gps_longitude' => 77.2090,
            'gps_captured' => true,
            'delivery_note' => 'Customer only needed 1 package',
        ]);

        $response->assertStatus(200);

        $delivery->refresh();
        $this->assertEquals(1, $delivery->delivered_package_count);
        $this->assertTrue($delivery->isPartialDelivery());
        $this->assertEquals('delivered', $delivery->status);
        $this->assertTrue($delivery->gps_captured);
    }

    #[Test]
    public function update_status_accepts_null_gps()
    {
        // Clarification #9: GPS nullable with timeout

        $delivery = $this->createDelivery($this->customer, $this->product, [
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
        $delivery1 = $this->createDelivery($this->customer, $this->product, [
            'unit_price' => 60.00,
            'total_amount' => 60.00,
            'delivery_date' => now()->toDateString(),
            'delivery_slot' => 'morning',
            'status' => 'assigned',
            'assigned_to' => $this->deliveryStaff->id,
        ]);

        $delivery2 = $this->createDelivery($this->customer, $this->product, [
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

        $this->assertEquals(2, $response->json('data.successful'));
        $this->assertEquals(0, $response->json('data.failed'));

        $delivery1->refresh();
        $delivery2->refresh();
        
        $this->assertEquals('delivered', $delivery1->status);
        $this->assertEquals('failed', $delivery2->status);
    }

    #[Test]
    public function staff_only_sees_their_assigned_deliveries()
    {
        $otherStaff = $this->createUser($this->branch, ['delivery_staff'], [
            'phone' => '9876543211',
        ]);

        // Delivery assigned to current staff
        $myDelivery = $this->createDelivery($this->customer, $this->product, [
            'unit_price' => 60.00,
            'total_amount' => 60.00,
            'delivery_date' => now()->toDateString(),
            'delivery_slot' => 'morning',
            'status' => 'assigned',
            'assigned_to' => $this->deliveryStaff->id,
        ]);

        // Delivery assigned to other staff
        $otherDelivery = $this->createDelivery($this->customer, $this->product, [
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
