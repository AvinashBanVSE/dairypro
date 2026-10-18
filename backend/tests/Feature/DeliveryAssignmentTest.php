<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Models\Branch;
use App\Models\Customer;
use App\Models\Delivery;
use App\Models\ProductVariant;
use App\Models\User;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;
use Tests\TestHelpers;

class DeliveryAssignmentTest extends TestCase
{
    use RefreshDatabase, TestHelpers;

    protected Branch $branch;

    protected User $manager;

    protected User $deliveryStaff1;

    protected User $deliveryStaff2;

    protected Customer $customer;

    protected ProductVariant $product;

    protected function setUp(): void
    {
        parent::setUp();
        $this->artisan('migrate');

        $this->branch = $this->createBranch();
        $this->manager = $this->createUser($this->branch, ['manager']);
        $this->deliveryStaff1 = $this->createUser($this->branch, ['delivery_staff'], ['name' => 'Staff 1']);
        $this->deliveryStaff2 = $this->createUser($this->branch, ['delivery_staff'], ['name' => 'Staff 2']);
        $this->customer = $this->createCustomer($this->branch);
        $this->product = $this->createProduct();
        $this->createPrice($this->product, $this->manager);

        $this->actingAsUser($this->manager);
    }

    #[Test]
    public function can_manually_assign_delivery_to_staff()
    {
        $delivery = $this->createDelivery($this->customer, $this->product);

        $response = $this->postJson("/api/v1/deliveries/{$delivery->id}/assign", [
            'assigned_to' => $this->deliveryStaff1->id,
        ]);

        $response->assertStatus(200);

        $delivery->refresh();
        $this->assertEquals($this->deliveryStaff1->id, $delivery->assigned_to);
        $this->assertNotNull($delivery->assigned_at);
        $this->assertEquals('assigned', $delivery->status);
    }

    #[Test]
    public function can_reassign_delivery_before_completion()
    {
        $delivery = $this->createDelivery($this->customer, $this->product, [
            'assigned_to' => $this->deliveryStaff1->id,
            'status' => 'assigned',
        ]);

        $response = $this->postJson("/api/v1/deliveries/{$delivery->id}/reassign", [
            'assigned_to' => $this->deliveryStaff2->id,
        ]);

        $response->assertStatus(200);

        $delivery->refresh();
        $this->assertEquals($this->deliveryStaff2->id, $delivery->assigned_to);
    }

    #[Test]
    public function cannot_reassign_completed_delivery()
    {
        $delivery = $this->createDelivery($this->customer, $this->product, [
            'assigned_to' => $this->deliveryStaff1->id,
            'status' => 'delivered',
            'completed_at' => now(),
        ]);

        $response = $this->postJson("/api/v1/deliveries/{$delivery->id}/reassign", [
            'assigned_to' => $this->deliveryStaff2->id,
        ]);

        // Should return 400 (business rule violation), not 403 (authorization)
        $response->assertStatus(400);
        $response->assertJsonPath('message', 'Cannot reassign delivery with status: delivered');

        $delivery->refresh();
        $this->assertEquals($this->deliveryStaff1->id, $delivery->assigned_to); // Unchanged
    }

    #[Test]
    public function auto_assignment_assigns_to_staff_with_fewest_deliveries_today()
    {
        // Staff 1 has 5 deliveries today
        for ($i = 0; $i < 5; $i++) {
            $this->createDelivery($this->customer, $this->product, [
                'assigned_to' => $this->deliveryStaff1->id,
                'delivery_date' => Carbon::today()->toDateString(),
            ]);
        }

        // Staff 2 has 2 deliveries today
        for ($i = 0; $i < 2; $i++) {
            $this->createDelivery($this->customer, $this->product, [
                'assigned_to' => $this->deliveryStaff2->id,
                'delivery_date' => Carbon::today()->toDateString(),
            ]);
        }

        // Create unassigned delivery for today
        $newDelivery = $this->createDelivery($this->customer, $this->product, [
            'delivery_date' => Carbon::today()->toDateString(),
            'status' => 'pending',
        ]);

        // Auto-assign
        $response = $this->postJson('/api/v1/deliveries/auto-assign', [
            'date' => Carbon::today()->toDateString(),
        ]);

        $response->assertStatus(200);

        // Should assign to Staff 2 (has fewer deliveries)
        $newDelivery->refresh();
        $this->assertEquals($this->deliveryStaff2->id, $newDelivery->assigned_to);
    }

    #[Test]
    public function auto_assignment_for_new_customer_uses_daily_count_not_all_time()
    {
        // Staff 1 has 100 deliveries all-time, but 0 today
        for ($i = 0; $i < 100; $i++) {
            $this->createDelivery($this->customer, $this->product, [
                'assigned_to' => $this->deliveryStaff1->id,
                'delivery_date' => Carbon::yesterday()->toDateString(),
            ]);
        }

        // Staff 2 has 5 deliveries all-time, but 3 today
        for ($i = 0; $i < 3; $i++) {
            $this->createDelivery($this->customer, $this->product, [
                'assigned_to' => $this->deliveryStaff2->id,
                'delivery_date' => Carbon::today()->toDateString(),
            ]);
        }

        // Create new customer delivery for today
        $newCustomer = $this->createCustomer($this->branch);
        $newDelivery = $this->createDelivery($newCustomer, $this->product, [
            'delivery_date' => Carbon::today()->toDateString(),
        ]);

        // Auto-assign
        $this->postJson('/api/v1/deliveries/auto-assign', [
            'date' => Carbon::today()->toDateString(),
        ]);

        // Should assign to Staff 1 (0 today) not Staff 2 (3 today)
        // Even though Staff 1 has 100 all-time
        $newDelivery->refresh();
        $this->assertEquals($this->deliveryStaff1->id, $newDelivery->assigned_to);
    }

    #[Test]
    public function delivery_status_transitions_are_valid()
    {
        $delivery = $this->createDelivery($this->customer, $this->product, [
            'status' => 'pending',
        ]);

        // pending → assigned
        $delivery->update(['status' => 'assigned', 'assigned_to' => $this->deliveryStaff1->id]);
        $this->assertEquals('assigned', $delivery->status);

        // assigned → delivered
        $delivery->update(['status' => 'delivered', 'completed_at' => now()]);
        $this->assertEquals('delivered', $delivery->status);
        $this->assertNotNull($delivery->completed_at);
    }

    #[Test]
    public function delivery_can_be_marked_failed()
    {
        $delivery = $this->createDelivery($this->customer, $this->product, [
            'assigned_to' => $this->deliveryStaff1->id,
            'status' => 'assigned',
        ]);

        $delivery->update([
            'status' => 'failed',
            'completed_at' => now(),
            'delivery_note' => 'Customer not home',
        ]);

        $this->assertEquals('failed', $delivery->status);
        $this->assertNotNull($delivery->completed_at);
        $this->assertEquals('Customer not home', $delivery->delivery_note);
    }

    #[Test]
    public function delivery_can_be_cancelled()
    {
        $delivery = $this->createDelivery($this->customer, $this->product, [
            'status' => 'pending',
        ]);

        $delivery->update([
            'status' => 'cancelled',
            'completed_at' => now(),
            'delivery_note' => 'Customer requested cancellation',
        ]);

        $this->assertEquals('cancelled', $delivery->status);
    }

    #[Test]
    public function gps_captured_flag_works_correctly()
    {
        // Delivery with GPS captured
        $delivery1 = $this->createDelivery($this->customer, $this->product, [
            'gps_latitude' => 19.0760,
            'gps_longitude' => 72.8777,
            'gps_captured' => true,
            'status' => 'delivered',
        ]);

        $this->assertTrue($delivery1->gps_captured);
        $this->assertNotNull($delivery1->gps_latitude);

        // Delivery without GPS (timeout)
        $delivery2 = $this->createDelivery($this->customer, $this->product, [
            'gps_latitude' => null,
            'gps_longitude' => null,
            'gps_captured' => false,
            'status' => 'delivered',
        ]);

        $this->assertFalse($delivery2->gps_captured);
        $this->assertNull($delivery2->gps_latitude);
    }

    #[Test]
    public function delivery_with_null_gps_still_completes()
    {
        // GPS timeout scenario - delivery should complete anyway
        $delivery = $this->createDelivery($this->customer, $this->product, [
            'assigned_to' => $this->deliveryStaff1->id,
            'status' => 'assigned',
        ]);

        // Update to delivered without GPS
        $delivery->update([
            'status' => 'delivered',
            'gps_latitude' => null,
            'gps_longitude' => null,
            'gps_captured' => false,
            'completed_at' => now(),
        ]);

        $this->assertEquals('delivered', $delivery->status);
        $this->assertNotNull($delivery->completed_at);
        $this->assertFalse($delivery->gps_captured);
    }
}
