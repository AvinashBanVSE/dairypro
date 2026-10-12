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
use Illuminate\Support\Facades\DB;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;
use Tests\TestHelpers;

/**
 * Regression tests for Phase 3 audit fixes:
 * - M3: deliveries unique constraint prevents duplicate generation
 * - H2/N2: mobile delivered_quantity is capped at the ordered quantity
 * - M1/M2: mobile path no longer drops discount / recomputes total_amount
 * - N3: DeliveryController::update commits delivered_package_count atomically
 * - M5: invoice due days config key now actually works
 * - M8: delivery stats actual_amount respects discount
 */
#[Group('audit-fixes')]
#[Group('phase3')]
class AuditPhase3FixesTest extends TestCase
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
        $this->deliveryStaff = $this->createUser($this->branch, ['delivery_staff'], [
            'phone' => '9876543210',
        ]);
        $this->customer = $this->createCustomer($this->branch);
        $this->product = $this->createProduct();
        $this->createPrice($this->product, $this->manager);
        $this->createInventory($this->branch, $this->product, 100.0);
    }

    #[Test]
    public function duplicate_delivery_for_same_subscription_date_slot_is_rejected()
    {
        $subscription = $this->createSubscription($this->customer, $this->product);

        $base = [
            'customer_id' => $this->customer->id,
            'product_variant_id' => $this->product->id,
            'subscription_id' => $subscription->id,
            'package_quantity' => 1,
            'unit_price' => 60.00,
            'total_amount' => 60.00,
            'delivery_date' => '2025-06-10',
            'delivery_slot' => 'morning',
            'status' => 'pending',
            'branch_id' => $this->branch->id,
            'business_id' => $this->branch->business_id,
        ];

        Delivery::create($base);

        // Second delivery for the same subscription/date/slot must violate the
        // unique constraint (audit M3) instead of silently duplicating billing.
        $this->assertThrows(
            fn () => Delivery::create($base),
            \Illuminate\Database\QueryException::class
        );
    }

    #[Test]
    public function mobile_update_rejects_delivered_quantity_above_ordered()
    {
        $delivery = $this->createDelivery($this->customer, $this->product, [
            'package_quantity' => 2,
            'unit_price' => 60.00,
            'total_amount' => 120.00,
            'delivery_date' => Carbon::today()->toDateString(),
            'delivery_slot' => 'morning',
            'status' => 'assigned',
            'assigned_to' => $this->deliveryStaff->id,
        ]);

        $this->actingAsUser($this->deliveryStaff);

        $this->putJson("/api/v1/mobile/deliveries/{$delivery->id}/update-status", [
            'status' => 'delivered',
            'delivered_quantity' => 5, // ordered only 2
        ])->assertStatus(400);

        $delivery->refresh();
        $this->assertEquals('assigned', $delivery->status);
        $this->assertNull($delivery->delivered_package_count);
    }

    #[Test]
    public function mobile_batch_sync_marks_over_delivery_as_failed_item()
    {
        $delivery = $this->createDelivery($this->customer, $this->product, [
            'package_quantity' => 2,
            'unit_price' => 60.00,
            'total_amount' => 120.00,
            'delivery_date' => Carbon::today()->toDateString(),
            'delivery_slot' => 'morning',
            'status' => 'assigned',
            'assigned_to' => $this->deliveryStaff->id,
        ]);

        $this->actingAsUser($this->deliveryStaff);

        $response = $this->postJson('/api/v1/mobile/deliveries/sync-batch', [
            'updates' => [
                [
                    'delivery_id' => $delivery->id,
                    'status' => 'delivered',
                    'delivered_quantity' => 3,
                ],
            ],
        ]);

        $response->assertStatus(200);
        $this->assertEquals(0, $response->json('data.successful'));
        $this->assertEquals(1, $response->json('data.failed'));
        $this->assertStringContainsString('exceeds', $response->json('data.results.failed.0.error'));

        $delivery->refresh();
        $this->assertEquals('assigned', $delivery->status);
    }

    #[Test]
    public function mobile_partial_delivery_preserves_discount_and_total_amount()
    {
        // Delivery with a discount: 2 packages x 60 = 120, minus 10 discount = 110.
        $delivery = $this->createDelivery($this->customer, $this->product, [
            'package_quantity' => 2,
            'unit_price' => 60.00,
            'discount_amount' => 10.00,
            'total_amount' => 110.00,
            'delivery_date' => Carbon::today()->toDateString(),
            'delivery_slot' => 'morning',
            'status' => 'assigned',
            'assigned_to' => $this->deliveryStaff->id,
        ]);

        $this->actingAsUser($this->deliveryStaff);

        $this->putJson("/api/v1/mobile/deliveries/{$delivery->id}/update-status", [
            'status' => 'delivered',
            'delivered_quantity' => 2, // full delivery
        ])->assertStatus(200);

        $delivery->refresh();

        // Audit M1: the mobile path must NOT overwrite total_amount with a
        // discount-free figure; the ordered (discounted) total is preserved and
        // billing follows the canonical getActualDeliveredAmount().
        $this->assertEquals(2, $delivery->delivered_package_count);
        $this->assertEquals(110.00, (float) $delivery->total_amount);
        $this->assertEquals(110.00, $delivery->getActualDeliveredAmount());
    }

    #[Test]
    public function dashboard_update_rolls_back_delivered_count_on_stock_failure()
    {
        // Insufficient stock: delivery needs 5 packages but only 2 available.
        DB::table('inventory')
            ->where('branch_id', $this->branch->id)
            ->where('product_variant_id', $this->product->id)
            ->update(['package_count' => 2]);

        $delivery = $this->createDelivery($this->customer, $this->product, [
            'package_quantity' => 5,
            'unit_price' => 60.00,
            'total_amount' => 300.00,
            'delivery_date' => Carbon::today()->toDateString(),
            'delivery_slot' => 'morning',
            'status' => 'pending',
        ]);

        $this->actingAsUser($this->manager);

        $this->putJson("/api/v1/deliveries/{$delivery->id}", [
            'status' => 'delivered',
            'delivered_quantity' => 5,
        ])->assertStatus(400);

        // Audit N3: the failed status change must roll back the persisted
        // delivered_package_count too — no partial commit.
        $delivery->refresh();
        $this->assertEquals('pending', $delivery->status);
        $this->assertNull($delivery->delivered_package_count);
    }

    #[Test]
    public function invoice_due_days_config_key_is_effective()
    {
        config(['invoice.due_days' => 10]);

        Delivery::create([
            'customer_id' => $this->customer->id,
            'product_variant_id' => $this->product->id,
            'package_quantity' => 1,
            'unit_price' => 60.00,
            'total_amount' => 60.00,
            'delivery_date' => '2025-06-01',
            'delivery_slot' => 'morning',
            'status' => 'delivered',
            'branch_id' => $this->branch->id,
            'business_id' => $this->branch->business_id,
        ]);

        $this->actingAsUser($this->manager);

        $this->postJson('/api/v1/invoices/generate-monthly', [
            'customer_id' => $this->customer->id,
            'month' => '2025-06',
        ])->assertStatus(201);

        $invoice = DB::table('invoices')
            ->where('customer_id', $this->customer->id)
            ->where('invoice_month', '2025-06')
            ->first();

        // June 30 + 1 day + 10 days = 2025-07-11 (audit M5: config now applies).
        $this->assertEquals('2025-07-11', $invoice->due_date);
    }

    #[Test]
    public function delivery_stats_actual_amount_respects_discount()
    {
        // Full delivery with discount: 2 x 60 = 120, minus 10 = 110.
        Delivery::create([
            'customer_id' => $this->customer->id,
            'product_variant_id' => $this->product->id,
            'package_quantity' => 2,
            'unit_price' => 60.00,
            'discount_amount' => 10.00,
            'total_amount' => 110.00,
            'delivery_date' => Carbon::today()->toDateString(),
            'delivery_slot' => 'morning',
            'status' => 'delivered',
            'delivered_package_count' => 2,
            'branch_id' => $this->branch->id,
            'business_id' => $this->branch->business_id,
        ]);

        $this->actingAsUser($this->manager);

        $response = $this->getJson('/api/v1/deliveries/stats/summary?date='.Carbon::today()->toDateString());

        $response->assertStatus(200);

        // Audit M8: actual_amount must equal the discounted 110, not 2 x 60 = 120.
        $this->assertEquals(110.00, (float) $response->json('data.actual_amount'));
    }
}
