<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Models\Branch;
use App\Models\Customer;
use App\Models\Delivery;
use App\Models\ProductVariant;
use App\Models\Subscription;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;
use Tests\TestHelpers;

/**
 * Regression tests for audit H3: manual monthly invoice generation must not
 * re-bill deliveries that were already collected at delivery time
 * (prepaid wallet consumption, pay-per-parcel payment). Postpaid and manual
 * (subscription-less) deliveries must still be invoiced as before.
 */
#[Group('audit-fixes')]
#[Group('billing')]
class AuditH3BillingTest extends TestCase
{
    use RefreshDatabase, TestHelpers;

    protected Branch $branch;

    protected User $manager;

    protected Customer $customer;

    protected ProductVariant $product;

    protected function setUp(): void
    {
        parent::setUp();
        $this->artisan('migrate');

        $this->branch = $this->createBranch();
        $this->manager = $this->createUser($this->branch, ['manager']);
        $this->customer = $this->createCustomer($this->branch);
        $this->product = $this->createProduct();
        $this->createPrice($this->product, $this->manager);

        $this->actingAsUser($this->manager);
    }

    private function createDeliveredForSubscription(string $billingType, string $date = '2025-06-01'): Delivery
    {
        $subscription = $this->createSubscription($this->customer, $this->product, [
            'billing_type' => $billingType,
            'delivery_slot' => 'morning',
        ]);

        return $this->createDelivery($this->customer, $this->product, [
            'subscription_id' => $subscription->id,
            'package_quantity' => 1,
            'unit_price' => 60.00,
            'total_amount' => 60.00,
            'delivery_date' => $date,
            'delivery_slot' => 'morning',
            'status' => 'delivered',
        ]);
    }

    private function createManualDeliveredDelivery(string $date = '2025-06-02'): Delivery
    {
        return $this->createDelivery($this->customer, $this->product, [
            'package_quantity' => 1,
            'unit_price' => 60.00,
            'total_amount' => 60.00,
            'delivery_date' => $date,
            'delivery_slot' => 'evening',
            'status' => 'delivered',
        ]);
    }

    private function invoiceTotal(): float
    {
        $invoice = DB::table('invoices')
            ->where('customer_id', $this->customer->id)
            ->where('invoice_month', '2025-06')
            ->first();

        return $invoice ? (float) $invoice->total_amount : 0.0;
    }

    #[Test]
    public function prepaid_delivery_is_not_included_in_manual_invoice()
    {
        $this->createDeliveredForSubscription('prepaid');

        $this->postJson('/api/v1/invoices/generate-monthly', [
            'customer_id' => $this->customer->id,
            'month' => '2025-06',
        ])->assertStatus(400); // nothing billable left

        $this->assertEquals(0.0, $this->invoiceTotal());
        $this->assertDatabaseMissing('invoices', [
            'customer_id' => $this->customer->id,
            'invoice_month' => '2025-06',
        ]);
    }

    #[Test]
    public function pay_per_parcel_delivery_is_not_included_in_manual_invoice()
    {
        $this->createDeliveredForSubscription('pay_per_parcel');

        $this->postJson('/api/v1/invoices/generate-monthly', [
            'customer_id' => $this->customer->id,
            'month' => '2025-06',
        ])->assertStatus(400);

        $this->assertEquals(0.0, $this->invoiceTotal());
    }

    #[Test]
    public function postpaid_delivery_is_still_included_in_manual_invoice()
    {
        $this->createDeliveredForSubscription('postpaid');

        $this->postJson('/api/v1/invoices/generate-monthly', [
            'customer_id' => $this->customer->id,
            'month' => '2025-06',
        ])->assertStatus(201);

        $this->assertEquals(60.00, $this->invoiceTotal());
    }

    #[Test]
    public function manual_delivery_without_subscription_is_still_included()
    {
        $this->createManualDeliveredDelivery();

        $this->postJson('/api/v1/invoices/generate-monthly', [
            'customer_id' => $this->customer->id,
            'month' => '2025-06',
        ])->assertStatus(201);

        $this->assertEquals(60.00, $this->invoiceTotal());
    }

    #[Test]
    public function mixed_customer_bills_only_postpaid_and_manual_deliveries()
    {
        $this->createDeliveredForSubscription('prepaid');
        $this->createDeliveredForSubscription('pay_per_parcel');
        $this->createDeliveredForSubscription('postpaid');
        $this->createManualDeliveredDelivery();

        $this->postJson('/api/v1/invoices/generate-monthly', [
            'customer_id' => $this->customer->id,
            'month' => '2025-06',
        ])->assertStatus(201);

        // 60 (postpaid) + 60 (manual) = 120; prepaid & pay-per-parcel excluded.
        $this->assertEquals(120.00, $this->invoiceTotal());

        $invoiceItems = DB::table('invoice_items')
            ->join('invoices', 'invoice_items.invoice_id', '=', 'invoices.id')
            ->where('invoices.customer_id', $this->customer->id)
            ->where('invoices.invoice_month', '2025-06')
            ->count();

        $this->assertEquals(2, $invoiceItems);
    }
}
