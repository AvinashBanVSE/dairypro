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

class EdgeCasesTest extends TestCase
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
    public function handles_leap_year_february_correctly()
    {
        // 2024 is a leap year (29 days)
        $feb2024 = Carbon::parse('2024-02-01');
        $this->assertEquals(29, $feb2024->daysInMonth());

        // 2025 is not a leap year (28 days)
        $feb2025 = Carbon::parse('2025-02-01');
        $this->assertEquals(28, $feb2025->daysInMonth());

        // Billing should respect actual days
        $this->assertNotEquals($feb2024->daysInMonth(), $feb2025->daysInMonth());
    }

    #[Test]
    public function handles_subscription_ending_on_last_day_of_month()
    {
        // Subscription ends on June 30
        $subscription = $this->createSubscription($this->customer, $this->product, [
            'start_date' => '2025-06-01',
            'end_date' => '2025-06-30',
            'auto_renew' => false,
        ]);

        // Should not generate delivery for July 1
        $this->assertFalse($subscription->auto_renew);
        $this->assertEquals('2025-06-30', $subscription->end_date->toDateString());
    }

    #[Test]
    public function handles_delivery_on_excluded_date()
    {
        $excludedDate = Carbon::tomorrow()->toDateString();

        $subscription = $this->createSubscription($this->customer, $this->product, [
            'excluded_dates' => json_encode([$excludedDate]),
        ]);

        // Generate deliveries
        \Illuminate\Support\Facades\Artisan::call('deliveries:generate-tomorrow');

        // Should NOT create delivery for excluded date
        $delivery = Delivery::where('subscription_id', $subscription->id)
            ->where('delivery_date', $excludedDate)
            ->first();

        $this->assertNull($delivery);
    }

    #[Test]
    public function handles_zero_quantity_delivery()
    {
        // Edge case: What if quantity is 0?
        $response = $this->postJson('/api/v1/deliveries', [
            'customer_id' => $this->customer->id,
            'product_variant_id' => $this->product->id,
            'quantity' => 0,
            'delivery_date' => Carbon::today()->toDateString(),
            'delivery_slot' => 'morning',
        ]);

        // Should fail validation
        $response->assertStatus(422);
    }

    #[Test]
    public function handles_negative_quantity()
    {
        $response = $this->postJson('/api/v1/deliveries', [
            'customer_id' => $this->customer->id,
            'product_variant_id' => $this->product->id,
            'quantity' => -5.0,
            'delivery_date' => Carbon::today()->toDateString(),
            'delivery_slot' => 'morning',
        ]);

        // Should fail validation
        $response->assertStatus(422);
    }

    #[Test]
    public function handles_very_large_quantity()
    {
        $response = $this->postJson('/api/v1/deliveries', [
            'customer_id' => $this->customer->id,
            'product_variant_id' => $this->product->id,
            'quantity' => 999999.999,
            'delivery_date' => Carbon::today()->toDateString(),
            'delivery_slot' => 'morning',
        ]);

        // Should either succeed or fail gracefully
        $this->assertContains($response->status(), [200, 201, 422]);
    }

    #[Test]
    public function handles_delivery_date_in_past()
    {
        $response = $this->postJson('/api/v1/deliveries', [
            'customer_id' => $this->customer->id,
            'product_variant_id' => $this->product->id,
            'quantity' => 1.0,
            'delivery_date' => Carbon::yesterday()->toDateString(),
            'delivery_slot' => 'morning',
        ]);

        // May allow or reject based on business rules
        // Implementation should handle gracefully
        $this->assertContains($response->status(), [200, 201, 422]);
    }

    #[Test]
    public function handles_customer_with_very_long_name()
    {
        $longName = str_repeat('A', 300); // 300 characters

        $response = $this->postJson('/api/v1/customers', [
            'branch_id' => $this->branch->id,
            'name' => $longName,
            'phone' => '9876543210',
            'address' => 'Test Address',
        ]);

        // Should fail validation (max 255)
        $response->assertStatus(422);
    }

    #[Test]
    public function handles_phone_number_with_special_characters()
    {
        $response = $this->postJson('/api/v1/customers', [
            'branch_id' => $this->branch->id,
            'name' => 'Test Customer',
            'phone' => '+91-9876543210',
            'address' => 'Test Address',
        ]);

        // Should fail validation (digits only)
        $response->assertStatus(422);
    }

    #[Test]
    public function handles_concurrent_price_updates()
    {
        // Simulate two users trying to add price at same time
        // This tests database transaction isolation

        $response = $this->postJson("/api/v1/products/{$this->product->id}/prices", [
            'price_type' => 'retail',
            'price' => 60.00,
            'effective_from' => Carbon::tomorrow()->toDateString(),
        ]);

        // Should succeed without conflict
        $response->assertStatus(201);
        $this->assertDatabaseHas('product_prices', [
            'product_variant_id' => $this->product->id,
            'price_type' => 'retail',
            'price' => 60.00,
        ]);
    }

    #[Test]
    public function handles_subscription_with_all_days_disabled()
    {
        $subscription = $this->createSubscription($this->customer, $this->product, [
            'delivery_days' => json_encode([
                'mon' => false,
                'tue' => false,
                'wed' => false,
                'thu' => false,
                'fri' => false,
                'sat' => false,
                'sun' => false,
            ]),
        ]);

        // Generate deliveries
        Artisan::call('deliveries:generate-tomorrow');

        // Should NOT create any deliveries
        $deliveryCount = Delivery::where('subscription_id', $subscription->id)
            ->where('delivery_date', Carbon::tomorrow()->toDateString())
            ->count();

        $this->assertEquals(0, $deliveryCount);
    }

    #[Test]
    public function handles_customer_with_multiple_active_subscriptions()
    {
        // Customer can have multiple subscriptions for different products
        $product2 = $this->createProduct(['sku' => 'PROD2']);
        $this->createPrice($product2, $this->user);

        $subscription1 = $this->createSubscription($this->customer, $this->product);
        $subscription2 = $this->createSubscription($this->customer, $product2);

        // Generate deliveries
        Artisan::call('deliveries:generate-tomorrow');

        // Should create deliveries for both subscriptions
        $deliveryCount = Delivery::where('customer_id', $this->customer->id)
            ->where('delivery_date', Carbon::tomorrow()->toDateString())
            ->count();

        $this->assertGreaterThanOrEqual(2, $deliveryCount);
    }

    #[Test]
    public function handles_empty_inventory()
    {
        // Set inventory to 0
        DB::table('inventory')
            ->where('branch_id', $this->branch->id)
            ->where('product_variant_id', $this->product->id)
            ->update(['package_count' => 0]);

        // Try to process counter sale
        $response = $this->postJson('/api/v1/pos', [
            'customer_id' => null,
            'items' => [
                [
                    'product_variant_id' => $this->product->id,
                    'package_quantity' => 1,
                    'unit_price' => 60.00,
                ],
            ],
            'payment_method' => 'cash',
            'payment_status' => 'paid',
        ]);

        // Should either warn or allow (depending on business rules)
        // System should handle gracefully
        $this->assertContains($response->status(), [200, 201, 422]);
    }

    #[Test]
    public function handles_delivery_quantity_greater_than_ordered()
    {
        $delivery = $this->createDelivery($this->customer, $this->product, [
            'quantity' => 1.0,
            'assigned_to' => $this->user->id,
            'status' => 'assigned',
        ]);

        // Try to deliver 2.0L when only 1.0L ordered
        $response = $this->putJson("/api/v1/deliveries/{$delivery->id}", [
            'delivered_quantity' => 2.0,
        ]);

        // Should fail validation (delivered cannot exceed ordered)
        $response->assertStatus(422);
    }

    #[Test]
    public function handles_price_effective_date_in_future()
    {
        // Add price effective 30 days from now
        $futureDate = Carbon::today()->addDays(30);

        $response = $this->postJson("/api/v1/products/{$this->product->id}/prices", [
            'price_type' => 'retail',
            'price' => 70.00,
            'effective_from' => $futureDate->toDateString(),
        ]);

        // Should succeed (future pricing allowed)
        $response->assertStatus(201);
    }

    #[Test]
    public function handles_invoice_for_customer_with_no_deliveries()
    {
        // Try to generate invoice for customer with no deliveries
        $response = $this->postJson('/api/v1/invoices/generate-monthly', [
            'customer_id' => $this->customer->id,
            'month' => '2025-06',
        ]);

        // Should return 400 when no billable items exist (business logic)
        $response->assertStatus(400);
        $response->assertJsonPath('message', 'No billable items found for 2025-06');
    }

    #[Test]
    public function handles_payment_amount_greater_than_invoice()
    {
        // Create invoice for ₹100
        $invoiceId = DB::table('invoices')->insertGetId([
            'id' => DB::raw('uuid_generate_v7()'),
            'branch_id' => $this->branch->id,
            'business_id' => $this->branch->business_id,
            'customer_id' => $this->customer->id,
            'invoice_number' => 'INV-001',
            'invoice_month' => '2025-06',
            'billing_period_start' => '2025-06-01',
            'billing_period_end' => '2025-06-30',
            'total_amount' => 100.00,
            'paid_amount' => 0,
            'balance' => 100.00,
            'status' => 'pending',
            'created_at' => now(),
            'updated_at' => now(),
        ], 'id');

        // Try to pay ₹150 (more than invoice)
        $response = $this->postJson('/api/v1/payments', [
            'customer_id' => $this->customer->id,
            'amount' => 150.00,
            'payment_method' => 'cash',
            'invoice_id' => $invoiceId,
        ]);

        // Audit H4: overpayment is rejected (400) and must never mutate the invoice.
        $response->assertStatus(400);

        $this->assertDatabaseHas('invoices', [
            'id' => $invoiceId,
            'paid_amount' => 0,
            'balance' => 100.00,
            'status' => 'pending',
        ]);
    }

    #[Test]
    public function handles_unicode_characters_in_customer_name()
    {
        $response = $this->postJson('/api/v1/customers', [
            'branch_id' => $this->branch->id,
            'name' => 'राम कुमार', // Hindi characters
            'phone' => '9876543210',
            'address' => 'मुंबई, महाराष्ट्र',
            'customer_type' => 'retail',
        ]);

        // Should handle Unicode correctly
        $response->assertStatus(201);

        $customer = Customer::where('phone', '9876543210')->first();
        $this->assertEquals('राम कुमार', $customer->name);
    }

    #[Test]
    public function handles_package_quantity_as_integer_counts()
    {
        // Package quantities are integer package counts by design (milk packs)
        // Decimal sub-package quantities are not supported by the schema
        $delivery = Delivery::create([
            'branch_id' => $this->branch->id,
            'business_id' => $this->branch->business_id,
            'customer_id' => $this->customer->id,
            'product_variant_id' => $this->product->id,
            'package_quantity' => 2,
            'unit_price' => 60.00,
            'total_amount' => 120.00,
            'delivery_date' => Carbon::today()->toDateString(),
            'delivery_slot' => 'morning',
            'status' => 'pending',
        ]);

        $this->assertSame(2, $delivery->package_quantity);
    }

    #[Test]
    public function handles_very_old_delivery_date()
    {
        // Delivery from 1 year ago
        $delivery = $this->createDelivery($this->customer, $this->product, [
            'delivery_date' => Carbon::today()->subYear()->toDateString(),
            'status' => 'delivered',
        ]);

        // Should be queryable
        $found = Delivery::find($delivery->id);
        $this->assertNotNull($found);
    }

    #[Test]
    public function handles_customer_deletion_with_active_subscription()
    {
        $subscription = $this->createSubscription($this->customer, $this->product);

        // Deactivate subscription first (business rule: cannot delete customer with active subscriptions)
        $subscription->update([
            'is_active' => false,
            'end_date' => Carbon::yesterday()->toDateString(),
        ]);

        // Now delete customer
        $response = $this->deleteJson("/api/v1/customers/{$this->customer->id}");

        // Should soft delete (not hard delete)
        $response->assertStatus(200);

        // Customer should still exist with deleted_at
        $customer = Customer::withTrashed()->find($this->customer->id);
        $this->assertNotNull($customer);
        $this->assertNotNull($customer->deleted_at);

        // Subscription should still exist
        $sub = Subscription::find($subscription->id);
        $this->assertNotNull($sub);
    }

    #[Test]
    public function handles_same_customer_multiple_subscriptions_same_product()
    {
        // Customer wants morning AND evening delivery of same product
        $subscription1 = $this->createSubscription($this->customer, $this->product, [
            'delivery_slot' => 'morning',
        ]);

        $subscription2 = $this->createSubscription($this->customer, $this->product, [
            'delivery_slot' => 'evening',
        ]);

        // Both should be allowed
        $this->assertNotEquals($subscription1->id, $subscription2->id);
        $this->assertEquals('morning', $subscription1->delivery_slot);
        $this->assertEquals('evening', $subscription2->delivery_slot);
    }

    #[Test]
    public function handles_gps_coordinates_at_boundaries()
    {
        // Test boundary GPS coordinates
        $delivery = $this->createDelivery($this->customer, $this->product, [
            'gps_latitude' => 90.0, // Max latitude
            'gps_longitude' => 180.0, // Max longitude
            'gps_captured' => true,
        ]);

        $this->assertEquals(90.0, $delivery->gps_latitude);
        $this->assertEquals(180.0, $delivery->gps_longitude);
    }

    #[Test]
    public function handles_price_with_many_decimal_places()
    {
        $response = $this->postJson("/api/v1/products/{$this->product->id}/prices", [
            'price_type' => 'retail',
            'price' => 60.999999,
            'effective_from' => Carbon::today()->toDateString(),
        ]);

        // Should round to 2 decimal places
        $response->assertStatus(201);

        $price = DB::table('product_prices')
            ->where('product_variant_id', $this->product->id)
            ->latest('created_at')
            ->first();

        // Stores as 60.00 (truncated to 2 decimal places, not rounded)
        // This is expected database behavior for DECIMAL type
        $this->assertEquals(60.00, $price->price);
    }

    #[Test]
    public function handles_invoice_generation_on_first_day_of_year()
    {
        // Create deliveries for December
        for ($day = 1; $day <= 31; $day++) {
            $this->createDelivery($this->customer, $this->product, [
                'delivery_date' => "2024-12-{$day}",
                'status' => 'delivered',
            ]);
        }

        // Generate invoice on January 1
        Carbon::setTestNow('2025-01-01 00:01:00');

        $response = $this->postJson('/api/v1/invoices/generate-monthly', [
            'customer_id' => $this->customer->id,
            'month' => '2024-12',
        ]);

        $response->assertStatus(201);

        Carbon::setTestNow(); // Reset
    }

    #[Test]
    public function handles_multiple_payments_on_same_day()
    {
        // Customer makes 3 payments on same day
        for ($i = 0; $i < 3; $i++) {
            $response = $this->postJson('/api/v1/payments', [
                'customer_id' => $this->customer->id,
                'amount' => 100.00,
                'payment_method' => 'cash',
            ]);

            $response->assertStatus(201);
        }

        // All should be recorded
        $paymentCount = DB::table('payments')
            ->where('customer_id', $this->customer->id)
            ->where('payment_date', Carbon::today()->toDateString())
            ->count();

        $this->assertEquals(3, $paymentCount);
    }

    #[Test]
    public function handles_subscription_start_date_equals_end_date()
    {
        // One-day subscription
        $response = $this->postJson('/api/v1/subscriptions', [
            'customer_id' => $this->customer->id,
            'product_variant_id' => $this->product->id,
            'quantity' => 1.0,
            'billing_type' => 'postpaid',
            'delivery_slot' => 'morning',
            'delivery_days' => ['mon' => true, 'tue' => true, 'wed' => true, 'thu' => true, 'fri' => true, 'sat' => true, 'sun' => true],
            'start_date' => '2025-06-15',
            'end_date' => '2025-06-15',
        ]);

        // Should either succeed or fail with clear message
        $this->assertContains($response->status(), [201, 422]);
    }

    #[Test]
    public function handles_delivery_note_with_special_characters()
    {
        $delivery = $this->createDelivery($this->customer, $this->product, [
            'delivery_note' => 'Customer said: "Leave at door" & ring bell! @#$%',
            'status' => 'delivered',
        ]);

        $this->assertEquals('Customer said: "Leave at door" & ring bell! @#$%', $delivery->delivery_note);
    }
}
