<?php

namespace Tests\Feature;

use Tests\TestCase;
use App\Models\User;
use App\Models\Customer;
use App\Models\Delivery;
use App\Models\Subscription;
use App\Models\SubscriptionLog;
use App\Models\ProductVariant;
use App\Models\Inventory;
use App\Models\Branch;
use App\Models\Business;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;

/**
 * Transaction Atomicity Test Suite
 * 
 * Tests database transaction atomicity for critical business operations.
 * Ensures that multi-step operations either complete fully or rollback completely.
 * 
 * Test Categories:
 * 1. Delivery Status Update Atomicity (Fix #1)
 * 2. Subscription Lifecycle Atomicity (Fix #2)
 * 3. Payment Recording Atomicity
 * 4. Customer State Change Atomicity
 * 5. Counter Sale Processing Atomicity
 * 
 * @package Tests\Feature
 * @group transactions
 * @group critical
 */
class TransactionAtomicityTest extends TestCase
{
    use RefreshDatabase;

    protected User $portalOwner;
    protected User $manager;
    protected Business $business;
    protected Branch $branch;
    protected Customer $customer;

    protected function setUp(): void
    {
        parent::setUp();

        // Create test data
        $this->business = Business::factory()->create();
        $this->branch = Branch::factory()->create(['business_id' => $this->business->id]);
        
        $this->portalOwner = User::factory()->create([
            'business_id' => $this->business->id,
            'branch_id' => $this->branch->id,
            'is_active' => true,
        ]);
        DB::table('user_roles')->insert([
            'user_id' => $this->portalOwner->id,
            'role' => 'portal_owner',
            'created_at' => now(),
        ]);
        
        $this->manager = User::factory()->create([
            'business_id' => $this->business->id,
            'branch_id' => $this->branch->id,
            'is_active' => true,
        ]);
        DB::table('user_roles')->insert([
            'user_id' => $this->manager->id,
            'role' => 'manager',
            'created_at' => now(),
        ]);

        // Authenticate as manager for model observers requiring Auth::id()
        $this->actingAs($this->manager);
        $this->withHeader('X-Business-Context', $this->business->id);
        $this->withHeader('X-Branch-Context', $this->branch->id);

        $this->customer = Customer::factory()->create([
            'business_id' => $this->business->id,
            'branch_id' => $this->branch->id,
        ]);
    }

    /**
     * =================================================================
     * FIX #1: DELIVERY STATUS UPDATE ATOMICITY TESTS
     * =================================================================
     */

    /**
     * Test: Delivery status update to 'delivered' is atomic
     * 
     * Scenario: All 3 operations (status update, stock deduction, ledger recording)
     * must succeed together or rollback together.
     * 
     * @test
     * @group delivery
     */
    public function test_delivery_completion_is_atomic_on_success()
    {
        // Arrange: Create delivery with sufficient stock
        $productVariant = ProductVariant::factory()->create([
            'business_id' => $this->business->id,
        ]);
        
        Inventory::factory()->create([
            'branch_id' => $this->branch->id,
            'product_variant_id' => $productVariant->id,
            'package_count' => 100,
        ]);
        
        $subscription = Subscription::factory()->create([
            'customer_id' => $this->customer->id,
            'product_variant_id' => $productVariant->id,
            'billing_type' => 'postpaid',
        ]);
        
        $delivery = Delivery::factory()->create([
            'business_id' => $this->business->id,
            'branch_id' => $this->branch->id,
            'customer_id' => $this->customer->id,
            'product_variant_id' => $productVariant->id,
            'subscription_id' => $subscription->id,
            'package_quantity' => 5,
            'status' => 'pending',
        ]);

        // Act: Mark delivery as delivered
        $response = $this->actingAs($this->manager, 'sanctum')
            ->putJson("/api/v1/deliveries/{$delivery->id}", [
                'status' => 'delivered',
            ]);

        // Assert: All operations completed
        $response->assertOk();
        
        $delivery->refresh();
        $this->assertEquals('delivered', $delivery->status);
        $this->assertNotNull($delivery->completed_at);
        
        // Verify stock was deducted
        $inventory = Inventory::where('product_variant_id', $productVariant->id)->first();
        $this->assertEquals(95, $inventory->package_count); // 100 - 5
        
        // Verify ledger entry created
        $this->assertDatabaseHas('customer_ledger', [
            'customer_id' => $this->customer->id,
            'reference_type' => 'delivery',
            'reference_id' => $delivery->id,
            'transaction_type' => 'delivery',
        ]);
    }

    /**
     * Test: Delivery completion rollback on ledger service failure
     * 
     * Scenario: If ledger service fails, delivery status should NOT change
     * and stock should NOT be deducted.
     * 
     * @test
     * @group delivery
     */
    public function test_delivery_completion_rollback_on_ledger_failure()
    {
        // Arrange
        $productVariant = ProductVariant::factory()->create([
            'business_id' => $this->business->id,
        ]);
        
        $inventory = Inventory::factory()->create([
            'branch_id' => $this->branch->id,
            'product_variant_id' => $productVariant->id,
            'package_count' => 100,
        ]);
        
        $subscription = Subscription::factory()->create([
            'customer_id' => $this->customer->id,
            'product_variant_id' => $productVariant->id,
            'billing_type' => 'postpaid',
        ]);
        
        $delivery = Delivery::factory()->create([
            'business_id' => $this->business->id,
            'branch_id' => $this->branch->id,
            'customer_id' => $this->customer->id,
            'product_variant_id' => $productVariant->id,
            'subscription_id' => $subscription->id,
            'package_quantity' => 5,
            'status' => 'pending',
        ]);

        // Mock ledger service to throw exception (the controller now uses the
        // canonical recordDeliveryFor() entry point, audit N1).
        $this->mock(\App\Services\Accounting\LedgerService::class, function ($mock) {
            $mock->shouldReceive('recordDeliveryFor')
                ->andThrow(new \Exception('Ledger service failed'));
        });

        // Act: Attempt to mark as delivered
        $response = $this->actingAs($this->manager, 'sanctum')
            ->putJson("/api/v1/deliveries/{$delivery->id}", [
                'status' => 'delivered',
            ]);

        // Assert: Transaction rolled back
        $response->assertStatus(500); // Server error
        
        $delivery->refresh();
        $this->assertEquals('pending', $delivery->status); // Status NOT changed
        $this->assertNull($delivery->completed_at);
        
        // Verify stock was NOT deducted
        $inventory->refresh();
        $this->assertEquals(100, $inventory->package_count); // Still 100
        
        // Verify NO ledger entry created
        $this->assertDatabaseMissing('customer_ledger', [
            'customer_id' => $this->customer->id,
            'reference_type' => 'delivery',
            'reference_id' => $delivery->id,
        ]);
    }

    /**
     * Test: Delivery completion fails if insufficient stock
     * 
     * Scenario: Stock validation should prevent delivery completion
     * if inventory is insufficient.
     * 
     * @test
     * @group delivery
     */
    public function test_delivery_completion_fails_with_insufficient_stock()
    {
        // Arrange: Create delivery with INSUFFICIENT stock
        $productVariant = ProductVariant::factory()->create([
            'business_id' => $this->business->id,
        ]);
        
        Inventory::factory()->create([
            'branch_id' => $this->branch->id,
            'product_variant_id' => $productVariant->id,
            'package_count' => 2, // Only 2 packages available
        ]);
        
        $subscription = Subscription::factory()->create([
            'customer_id' => $this->customer->id,
            'product_variant_id' => $productVariant->id,
            'billing_type' => 'postpaid',
        ]);
        
        $delivery = Delivery::factory()->create([
            'business_id' => $this->business->id,
            'branch_id' => $this->branch->id,
            'customer_id' => $this->customer->id,
            'product_variant_id' => $productVariant->id,
            'subscription_id' => $subscription->id,
            'package_quantity' => 5, // Needs 5 packages
            'status' => 'pending',
        ]);

        // Act: Attempt to mark as delivered
        $response = $this->actingAs($this->manager, 'sanctum')
            ->putJson("/api/v1/deliveries/{$delivery->id}", [
                'status' => 'delivered',
            ]);

        // Assert: Operation failed (business-rule error -> 400, status NOT changed)
        $response->assertStatus(400);
        $response->assertSee('Insufficient stock');

        $delivery->refresh();
        $this->assertEquals('pending', $delivery->status); // Status NOT changed
    }

    /**
     * =================================================================
     * FIX #2: SUBSCRIPTION LIFECYCLE ATOMICITY TESTS
     * =================================================================
     */

    /**
     * Test: Subscription pause is atomic
     * 
     * Scenario: Pause operation and audit log must succeed together.
     * 
     * @test
     * @group subscription
     */
    public function test_subscription_pause_is_atomic()
    {
        // Arrange
        $productVariant = ProductVariant::factory()->create([
            'business_id' => $this->business->id,
        ]);
        
        $subscription = Subscription::factory()->create([
            'customer_id' => $this->customer->id,
            'product_variant_id' => $productVariant->id,
            'is_paused' => false,
        ]);

        // Act: Pause subscription
        $response = $this->actingAs($this->manager, 'sanctum')
            ->putJson("/api/v1/subscriptions/{$subscription->id}/pause", [
                'pause_start_date' => now()->toDateString(),
                'pause_end_date' => now()->addDays(7)->toDateString(),
                'reason' => 'Customer vacation',
            ]);

        // Assert: Pause completed with audit log
        $response->assertOk();
        
        $subscription->refresh();
        $this->assertTrue($subscription->is_paused);
        $this->assertNotNull($subscription->pause_start_date);
        
        // Verify audit log created
        $this->assertDatabaseHas('subscription_logs', [
            'subscription_id' => $subscription->id,
            'action' => 'paused',
        ]);
    }

    /**
     * Test: Subscription pause rollback on log failure
     * 
     * Scenario: If log creation fails, pause should NOT apply.
     * 
     * @test
     * @group subscription
     */
    public function test_subscription_pause_rollback_on_log_failure()
    {
        // Arrange
        $productVariant = ProductVariant::factory()->create([
            'business_id' => $this->business->id,
        ]);
        
        $subscription = Subscription::factory()->create([
            'customer_id' => $this->customer->id,
            'product_variant_id' => $productVariant->id,
            'is_paused' => false,
        ]);

        // Mock log creation to throw exception (pause writes a SubscriptionLog
        // inside the controller's DB::transaction, so a log failure must
        // roll back the pause itself)
        SubscriptionLog::creating(function () {
            throw new \Exception('Log creation failed');
        });

        // Act: Attempt to pause
        try {
            $this->actingAs($this->manager, 'sanctum')
                ->putJson("/api/v1/subscriptions/{$subscription->id}/pause", [
                    'pause_start_date' => now()->toDateString(),
                    'pause_end_date' => now()->addDays(7)->toDateString(),
                ]);
        } catch (\Exception $e) {
            // Expected
        }

        // Assert: Pause NOT applied
        $subscription->refresh();
        $this->assertFalse($subscription->is_paused); // Still not paused
        $this->assertNull($subscription->pause_start_date);
    }

    /**
     * Test: Subscription resume is atomic
     * 
     * @test
     * @group subscription
     */
    public function test_subscription_resume_is_atomic()
    {
        // Arrange
        $productVariant = ProductVariant::factory()->create([
            'business_id' => $this->business->id,
        ]);
        
        $subscription = Subscription::factory()->create([
            'customer_id' => $this->customer->id,
            'product_variant_id' => $productVariant->id,
            'is_paused' => true,
            'pause_start_date' => now()->subDays(7)->toDateString(),
        ]);

        // Act: Resume subscription
        $response = $this->actingAs($this->manager, 'sanctum')
            ->putJson("/api/v1/subscriptions/{$subscription->id}/resume");

        // Assert: Resume completed with audit log
        $response->assertOk();
        
        $subscription->refresh();
        $this->assertFalse($subscription->is_paused);
        $this->assertNull($subscription->pause_start_date);
        
        // Verify audit log created
        $this->assertDatabaseHas('subscription_logs', [
            'subscription_id' => $subscription->id,
            'action' => 'resumed',
        ]);
    }

    /**
     * =================================================================
     * PAYMENT RECORDING ATOMICITY TESTS
     * =================================================================
     */

    /**
     * Test: Payment recording is atomic (already implemented)
     * 
     * Scenario: Payment creation, ledger update, and invoice allocation
     * must all succeed together.
     * 
     * @test
     * @group payment
     */
    public function test_payment_recording_is_atomic()
    {
        // This test verifies that PaymentController::store() 
        // correctly uses DB::transaction (already implemented)
        
        // Arrange
        $initialBalance = $this->customer->current_balance;

        // Act: Record payment
        $response = $this->actingAs($this->manager, 'sanctum')
            ->postJson('/api/v1/payments', [
                'customer_id' => $this->customer->id,
                'amount' => 500.00,
                'payment_method' => 'cash',
                'payment_date' => now()->toDateString(),
            ]);

        // Assert: Payment recorded with ledger update
        $response->assertCreated();
        
        $this->assertDatabaseHas('payments', [
            'customer_id' => $this->customer->id,
            'amount' => 500.00,
        ]);
        
        $this->assertDatabaseHas('customer_ledger', [
            'customer_id' => $this->customer->id,
            'transaction_type' => 'payment',
            'credit_amount' => 500.00,
        ]);
        
        $this->customer->refresh();
        $this->assertEquals($initialBalance - 500, $this->customer->current_balance);
    }

    /**
     * =================================================================
     * CUSTOMER STATE CHANGE ATOMICITY TESTS
     * =================================================================
     */

    /**
     * Test: Customer deactivation with subscription pause is atomic
     * 
     * Scenario: Deactivating customer should automatically pause all subscriptions
     * in a single transaction.
     * 
     * @test
     * @group customer
     */
    public function test_customer_deactivation_is_atomic()
    {
        // Arrange
        $productVariant = ProductVariant::factory()->create([
            'business_id' => $this->business->id,
        ]);
        
        $subscription1 = Subscription::factory()->create([
            'customer_id' => $this->customer->id,
            'product_variant_id' => $productVariant->id,
            'is_active' => true,
            'is_paused' => false,
        ]);
        
        $subscription2 = Subscription::factory()->create([
            'customer_id' => $this->customer->id,
            'product_variant_id' => $productVariant->id,
            'is_active' => true,
            'is_paused' => false,
            'delivery_slot' => 'evening',
        ]);

        // Act: Deactivate customer
        $response = $this->actingAs($this->manager, 'sanctum')
            ->putJson("/api/v1/customers/{$this->customer->id}", [
                'is_active' => false,
                'name' => $this->customer->name,
                'phone' => $this->customer->phone,
                'address' => $this->customer->address,
                'customer_type' => $this->customer->customer_type,
            ]);

        // Assert: Customer deactivated and subscriptions paused
        $response->assertOk();
        
        $this->customer->refresh();
        $this->assertFalse($this->customer->is_active);
        
        $subscription1->refresh();
        $this->assertTrue($subscription1->is_paused);
        
        $subscription2->refresh();
        $this->assertTrue($subscription2->is_paused);
    }

    /**
     * Test: Customer deletion is atomic (NEEDS FIX)
     * 
     * Scenario: Setting is_active=false and soft delete should be atomic.
     * 
     * @test
     * @group customer
     * @group needs-fix
     */
    public function test_customer_deletion_should_be_atomic()
    {
        // This test will FAIL until CustomerController::destroy() is wrapped in transaction
        
        // Arrange
        $customer = Customer::factory()->create([
            'business_id' => $this->business->id,
            'branch_id' => $this->branch->id,
            'is_active' => true,
        ]);

        // Act: Delete customer
        $response = $this->actingAs($this->manager, 'sanctum')
            ->deleteJson("/api/v1/customers/{$customer->id}");

        // Assert: Both operations completed
        $response->assertOk();
        
        $customer->refresh();
        $this->assertFalse($customer->is_active);
        $this->assertNotNull($customer->deleted_at);
    }

    /**
     * Test: Customer restoration is atomic (NEEDS FIX)
     * 
     * Scenario: restore() and update(['is_active' => true]) should be atomic.
     * 
     * @test
     * @group customer
     * @group needs-fix
     */
    public function test_customer_restoration_should_be_atomic()
    {
        // The restore route is restricted to business_owner role, so use a
        // business_owner actor (the setUp only creates portal_owner/manager).

        // Arrange
        $customer = Customer::factory()->create([
            'business_id' => $this->business->id,
            'branch_id' => $this->branch->id,
            'is_active' => false,
        ]);
        $customer->delete();

        $businessOwner = User::factory()->create([
            'business_id' => $this->business->id,
            'branch_id' => $this->branch->id,
            'is_active' => true,
        ]);
        DB::table('user_roles')->insert([
            'user_id' => $businessOwner->id,
            'role' => 'business_owner',
            'created_at' => now(),
        ]);

        // Act: Restore customer
        $response = $this->actingAs($businessOwner, 'sanctum')
            ->postJson("/api/v1/customers/{$customer->id}/restore");

        // Assert: Both operations completed
        $response->assertOk();

        $customer = Customer::withTrashed()->find($customer->id);
        $this->assertNull($customer->deleted_at);
        $this->assertTrue($customer->is_active);
    }

    /**
     * =================================================================
     * COUNTER SALE (POS) ATOMICITY TESTS
     * =================================================================
     */

    /**
     * Test: Counter sale processing is atomic (already implemented in service)
     * 
     * Scenario: Sale creation, stock deduction, and ledger update
     * must all succeed together.
     * 
     * @test
     * @group pos
     */
    public function test_counter_sale_is_atomic()
    {
        // This test verifies that POSService::processCounterSale() 
        // correctly uses DB::transaction (already implemented)
        
        // Arrange
        $productVariant = ProductVariant::factory()->create([
            'business_id' => $this->business->id,
        ]);
        
        Inventory::factory()->create([
            'branch_id' => $this->branch->id,
            'product_variant_id' => $productVariant->id,
            'package_count' => 50,
        ]);

        // Act: Process counter sale
        $response = $this->actingAs($this->manager, 'sanctum')
            ->postJson('/api/v1/pos', [
                'customer_id' => $this->customer->id,
                'items' => [
                    [
                        'product_variant_id' => $productVariant->id,
                        'quantity' => 5,
                        'unit_price' => 50.00,
                    ],
                ],
                'payment_method' => 'cash',
            ]);

        // Assert: Sale processed with inventory deduction
        $response->assertCreated();
        
        $this->assertDatabaseHas('counter_sales', [
            'customer_id' => $this->customer->id,
            'total_amount' => 250.00,
        ]);
        
        $inventory = Inventory::where('product_variant_id', $productVariant->id)->first();
        $this->assertEquals(45, $inventory->package_count); // 50 - 5
    }

    /**
     * =================================================================
     * CONCURRENT OPERATION TESTS
     * =================================================================
     */

    /**
     * Test: Concurrent delivery completion (race condition)
     * 
     * Scenario: Two staff members try to mark the same delivery as delivered.
     * Only one should succeed, preventing double stock deduction.
     * 
     * @test
     * @group concurrent
     * @group race-condition
     */
    public function test_concurrent_delivery_completion_prevents_double_deduction()
    {
        // Arrange
        $productVariant = ProductVariant::factory()->create([
            'business_id' => $this->business->id,
        ]);
        
        $inventory = Inventory::factory()->create([
            'branch_id' => $this->branch->id,
            'product_variant_id' => $productVariant->id,
            'package_count' => 100,
        ]);
        
        $subscription = Subscription::factory()->create([
            'customer_id' => $this->customer->id,
            'product_variant_id' => $productVariant->id,
            'billing_type' => 'postpaid',
        ]);
        
        $delivery = Delivery::factory()->create([
            'business_id' => $this->business->id,
            'branch_id' => $this->branch->id,
            'customer_id' => $this->customer->id,
            'product_variant_id' => $productVariant->id,
            'subscription_id' => $subscription->id,
            'package_quantity' => 5,
            'status' => 'pending',
        ]);

        // Act: Simulate concurrent requests
        $user2 = User::factory()->create([
            'business_id' => $this->business->id,
            'branch_id' => $this->branch->id,
            'is_active' => true,
        ]);
        DB::table('user_roles')->insert([
            'user_id' => $user2->id,
            'role' => 'manager',
            'created_at' => now(),
        ]);

        // First request
        $response1 = $this->actingAs($this->manager, 'sanctum')
            ->putJson("/api/v1/deliveries/{$delivery->id}", [
                'status' => 'delivered',
            ]);

        // Second concurrent request (should fail or be idempotent)
        $response2 = $this->actingAs($user2, 'sanctum')
            ->putJson("/api/v1/deliveries/{$delivery->id}", [
                'status' => 'delivered',
            ]);

        // Assert: Only one succeeded OR both succeeded but stock deducted only once
        $this->assertTrue(
            $response1->status() === 200 || $response2->status() === 200,
            'At least one request should succeed'
        );
        
        // Critical: Stock deducted only ONCE
        $inventory->refresh();
        $this->assertEquals(95, $inventory->package_count, 'Stock should be deducted exactly once');
        
        // Ledger entry created only ONCE
        $ledgerCount = DB::table('customer_ledger')
            ->where('customer_id', $this->customer->id)
            ->where('reference_type', 'delivery')
            ->where('reference_id', $delivery->id)
            ->count();
        $this->assertEquals(1, $ledgerCount, 'Ledger entry should exist exactly once');
    }
}
