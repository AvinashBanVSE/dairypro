<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Models\Delivery;
use App\Models\Subscription;
use App\Services\Delivery\AutoAssignmentService;
use App\Services\Delivery\DeliveryGeneratorService;
use App\Services\Inventory\StockMovementService;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;
use Tests\TestHelpers;

class DeliveryManagementTest extends TestCase
{
    use RefreshDatabase, TestHelpers;

    protected $branch;

    protected $user;

    protected $customer;

    protected $product;

    protected $deliveryStaff1;

    protected $deliveryStaff2;

    protected function setUp(): void
    {
        parent::setUp();
        $this->artisan('migrate');

        $this->branch = $this->createBranch();
        $this->user = $this->createUser($this->branch, ['manager']);
        $this->actingAsUser($this->user);

        $this->deliveryStaff1 = $this->createUser($this->branch, ['delivery_staff']);
        $this->deliveryStaff2 = $this->createUser($this->branch, ['delivery_staff']);

        $this->customer = $this->createCustomer($this->branch, [
            'customer_code' => 'CUST001',
        ]);

        $this->product = $this->createProduct();
        $this->createPrice($this->product, $this->user, [
            'effective_from' => now()->toDateString(),
        ]);

        // Some delivery schedule tests generate deliveries for historical dates (June 2025).
        // Add a backdated price so getPriceForDate() finds a price for those dates.
        $this->createPrice($this->product, $this->user, [
            'effective_from' => '2025-01-01',
        ]);

        $this->createInventory($this->branch, $this->product, 100.0);
    }

    #[Test]
    public function partial_delivery_deducts_only_delivered_quantity()
    {
        // Clarification #8: Partial delivery support

        $delivery = Delivery::create([
            'customer_id' => $this->customer->id,
            'product_variant_id' => $this->product->id,
            'package_quantity' => 2, // Ordered 2 packages
            'unit_price' => 60.00,
            'total_amount' => 120.00,
            'delivery_date' => now()->toDateString(),
            'delivery_slot' => 'morning',
            'status' => 'pending',
        ]);

        $stockService = app(StockMovementService::class);

        // Update to delivered with partial quantity
        $delivery->update([
            'delivered_package_count' => 1, // Only delivered 1 package
            'status' => 'delivered',
            'completed_at' => now(),
        ]);

        // Stock deduction should use delivered_quantity
        $stockService->deductForDelivery($delivery->fresh());

        $inventory = \App\Models\Inventory::where('product_variant_id', $this->product->id)->first();

        // 100 - 1 = 99 packages (not 100 - 2 = 98)
        $this->assertEquals(99, $inventory->package_count);

        // Actual amount should be 1L * 60 = 60
        $this->assertEquals(60.00, $delivery->getActualDeliveredAmount());
    }

    #[Test]
    public function failed_delivery_does_not_deduct_stock()
    {
        // Clarification #2 & Rule R27: Failed deliveries are never billed

        $delivery = Delivery::create([
            'customer_id' => $this->customer->id,
            'product_variant_id' => $this->product->id,
            'package_quantity' => 2,
            'unit_price' => 60.00,
            'total_amount' => 120.00,
            'delivery_date' => now()->toDateString(),
            'delivery_slot' => 'morning',
            'status' => 'assigned',
            'assigned_to' => $this->deliveryStaff1->id,
        ]);

        // Mark as failed
        $delivery->update([
            'status' => 'failed',
            'completed_at' => now(),
        ]);

        // Stock should NOT be deducted
        $inventory = \App\Models\Inventory::where('product_variant_id', $this->product->id)->first();
        $this->assertEquals(100, $inventory->package_count);
    }

    #[Test]
    public function cancelled_delivery_does_not_deduct_stock()
    {
        $delivery = Delivery::create([
            'customer_id' => $this->customer->id,
            'product_variant_id' => $this->product->id,
            'package_quantity' => 2,
            'unit_price' => 60.00,
            'total_amount' => 120.00,
            'delivery_date' => now()->toDateString(),
            'delivery_slot' => 'morning',
            'status' => 'assigned',
            'assigned_to' => $this->deliveryStaff1->id,
        ]);

        $delivery->update([
            'status' => 'cancelled',
            'completed_at' => now(),
        ]);

        $inventory = \App\Models\Inventory::where('product_variant_id', $this->product->id)->first();
        $this->assertEquals(100, $inventory->package_count);
    }

    #[Test]
    public function auto_assignment_assigns_to_staff_with_fewest_deliveries_today()
    {
        // Clarification #4: Auto-assignment based on daily load

        $today = now()->toDateString();

        // Give staff1 two deliveries already
        Delivery::create([
            'customer_id' => $this->customer->id,
            'product_variant_id' => $this->product->id,
            'package_quantity' => 1,
            'unit_price' => 60.00,
            'total_amount' => 60.00,
            'delivery_date' => $today,
            'delivery_slot' => 'morning',
            'status' => 'assigned',
            'assigned_to' => $this->deliveryStaff1->id,
        ]);

        Delivery::create([
            'customer_id' => $this->customer->id,
            'product_variant_id' => $this->product->id,
            'package_quantity' => 1,
            'unit_price' => 60.00,
            'total_amount' => 60.00,
            'delivery_date' => $today,
            'delivery_slot' => 'morning',
            'status' => 'assigned',
            'assigned_to' => $this->deliveryStaff1->id,
        ]);

        // Give staff2 one delivery
        Delivery::create([
            'customer_id' => $this->customer->id,
            'product_variant_id' => $this->product->id,
            'package_quantity' => 1,
            'unit_price' => 60.00,
            'total_amount' => 60.00,
            'delivery_date' => $today,
            'delivery_slot' => 'morning',
            'status' => 'assigned',
            'assigned_to' => $this->deliveryStaff2->id,
        ]);

        // Create new delivery for assignment
        $newDelivery = Delivery::create([
            'customer_id' => $this->customer->id,
            'product_variant_id' => $this->product->id,
            'package_quantity' => 1,
            'unit_price' => 60.00,
            'total_amount' => 60.00,
            'delivery_date' => $today,
            'delivery_slot' => 'morning',
            'status' => 'pending',
        ]);

        $assignmentService = app(AutoAssignmentService::class);
        $suggestedStaff = $assignmentService->suggestAssignment($newDelivery);

        // Should suggest staff2 (has fewer deliveries)
        $this->assertEquals($this->deliveryStaff2->id, $suggestedStaff);
    }

    #[Test]
    public function gps_can_be_null_with_flag_set()
    {
        // Clarification #9: GPS nullable with warning flag

        $delivery = Delivery::create([
            'customer_id' => $this->customer->id,
            'product_variant_id' => $this->product->id,
            'package_quantity' => 1,
            'unit_price' => 60.00,
            'total_amount' => 60.00,
            'delivery_date' => now()->toDateString(),
            'delivery_slot' => 'morning',
            'status' => 'pending',
        ]);

        // Update with null GPS (timeout scenario)
        $delivery->update([
            'status' => 'delivered',
            'gps_latitude' => null,
            'gps_longitude' => null,
            'gps_captured' => false,
            'completed_at' => now(),
        ]);

        $this->assertNull($delivery->gps_latitude);
        $this->assertNull($delivery->gps_longitude);
        $this->assertFalse($delivery->gps_captured);
        $this->assertEquals('delivered', $delivery->status);
    }

    #[Test]
    public function delivery_cannot_be_reassigned_after_completion()
    {
        // Rule R6: Reassignment is time-bound

        $delivery = Delivery::create([
            'customer_id' => $this->customer->id,
            'product_variant_id' => $this->product->id,
            'package_quantity' => 1,
            'unit_price' => 60.00,
            'total_amount' => 60.00,
            'delivery_date' => now()->toDateString(),
            'delivery_slot' => 'morning',
            'status' => 'assigned',
            'assigned_to' => $this->deliveryStaff1->id,
        ]);

        // Mark as delivered
        $delivery->update([
            'status' => 'delivered',
            'completed_at' => now(),
        ]);

        $assignmentService = app(AutoAssignmentService::class);

        // Attempting reassignment should throw exception
        $this->expectException(\Exception::class);
        $this->expectExceptionMessage('Cannot reassign delivery with status: delivered');

        $assignmentService->reassignDelivery($delivery->id, $this->deliveryStaff2->id);
    }

    #[Test]
    public function delivery_generation_respects_day_of_week()
    {
        // Create subscription for Mon/Wed/Fri only
        $subscription = $this->createSubscription($this->customer, $this->product, [
            'billing_type' => 'postpaid',
            'delivery_schedule_type' => 'custom',
            'delivery_days' => [
                'mon' => true,
                'tue' => false,
                'wed' => true,
                'thu' => false,
                'fri' => true,
                'sat' => false,
                'sun' => false,
            ],
            'start_date' => '2025-06-01',
            'is_active' => true,
            'is_paused' => false,
        ]);

        $generatorService = app(DeliveryGeneratorService::class);

        // Monday - should generate
        $deliveries = $generatorService->generateForDate(Carbon::parse('2025-06-02')); // Monday
        $this->assertEquals(1, $deliveries->count());

        // Tuesday - should NOT generate
        $deliveries = $generatorService->generateForDate(Carbon::parse('2025-06-03')); // Tuesday
        $this->assertEquals(0, $deliveries->count());

        // Wednesday - should generate
        $deliveries = $generatorService->generateForDate(Carbon::parse('2025-06-04')); // Wednesday
        $this->assertEquals(1, $deliveries->count());
    }

    #[Test]
    public function delivery_generation_respects_excluded_dates()
    {
        $subscription = $this->createSubscription($this->customer, $this->product, [
            'billing_type' => 'postpaid',
            'delivery_schedule_type' => 'custom',
            'delivery_days' => [
                'mon' => true,
                'tue' => true,
                'wed' => true,
                'thu' => true,
                'fri' => true,
                'sat' => true,
                'sun' => true,
            ],
            'excluded_dates' => ['2025-06-15', '2025-10-24'], // Holidays
            'start_date' => '2025-06-01',
            'is_active' => true,
            'is_paused' => false,
        ]);

        $generatorService = app(DeliveryGeneratorService::class);

        // Normal day - should generate
        $deliveries = $generatorService->generateForDate(Carbon::parse('2025-06-14'));
        $this->assertEquals(1, $deliveries->count());

        // Excluded date - should NOT generate
        $deliveries = $generatorService->generateForDate(Carbon::parse('2025-06-15'));
        $this->assertEquals(0, $deliveries->count());
    }

    #[Test]
    public function paused_subscription_does_not_generate_deliveries()
    {
        $subscription = $this->createSubscription($this->customer, $this->product, [
            'billing_type' => 'postpaid',
            'delivery_schedule_type' => 'custom',
            'delivery_days' => [
                'mon' => true,
                'tue' => true,
                'wed' => true,
                'thu' => true,
                'fri' => true,
                'sat' => true,
                'sun' => true,
            ],
            'start_date' => '2025-06-01',
            'is_active' => true,
            'is_paused' => true, // Paused
            'pause_start_date' => '2025-06-01',
            'pause_end_date' => '2025-06-30',
        ]);

        $generatorService = app(DeliveryGeneratorService::class);

        $deliveries = $generatorService->generateForDate(Carbon::parse('2025-06-15'));
        $this->assertEquals(0, $deliveries->count());
    }
}
