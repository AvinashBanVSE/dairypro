<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Models\Branch;
use App\Models\Customer;
use App\Models\Delivery;
use App\Models\ProductVariant;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;
use Tests\TestHelpers;

/**
 * Regression tests for audit H3: monthly invoice generation must not bill
 * deliveries that were already collected at delivery time (prepaid wallet
 * consumption / pay-per-parcel). Only credit-based billable items (postpaid
 * and manual deliveries, unpaid counter sales) appear on the invoice.
 */
#[Group('audit-fixes')]
#[Group('h3')]
class AuditH3BillingFixesTest extends TestCase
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
        $this->createInventory($this->branch, $this->product, 100.0);

        $this->actingAsUser($this->manager);
    }

    private function deliveredForMonth(?string $billingType = null, bool $withSubscription = true): Delivery
    {
        $subscription = $withSubscription
            ? $this->createSubscription($this->customer, $this->product, ['billing_type' => $billingType])
            : null;

        return Delivery::create([
            'customer_id' => $this->customer->id,
            'product_variant_id' => $this->product->id,
            'subscription_id' => $subscription?->id,
            'package_quantity' => 1,
            'unit_price' => 60.00,
            'total_amount' => 60.00,
            'delivery_date' => '2025-06-01',
            'delivery_slot' => 'morning',
            'status' => 'delivered',
            'branch_id' => $this->branch->id,
            'business_id' => $this->branch->business_id,
        ]);
    }

    #[Test]
    public function prepaid_deliveries_are_not_billed_in_monthly_invoice()
    {
        $this->deliveredForMonth('prepaid', true);

        $this->postJson('/api/v1/invoices/generate-monthly', [
            'customer_id' => $this->customer->id,
            'month' => '2025-06',
        ])->assertStatus(400); // nothing billable

        $this->assertDatabaseMissing('invoices', [
            'customer_id' => $this->customer->id,
            'invoice_month' => '2025-06',
        ]);
    }

    #[Test]
    public function pay_per_parcel_deliveries_are_not_billed_in_monthly_invoice()
    {
        $this->deliveredForMonth('pay_per_parcel', true);

        $this->postJson('/api/v1/invoices/generate-monthly', [
            'customer_id' => $this->customer->id,
            'month' => '2025-06',
        ])->assertStatus(400);

        $this->assertDatabaseMissing('invoices', [
            'customer_id' => $this->customer->id,
            'invoice_month' => '2025-06',
        ]);
    }

    #[Test]
    public function postpaid_and_manual_deliveries_are_still_billed()
    {
        $this->deliveredForMonth('postpaid', true); // 60
        $this->deliveredForMonth(null, false);       // manual delivery, 60

        $this->postJson('/api/v1/invoices/generate-monthly', [
            'customer_id' => $this->customer->id,
            'month' => '2025-06',
        ])->assertStatus(201);

        $invoice = DB::table('invoices')
            ->where('customer_id', $this->customer->id)
            ->where('invoice_month', '2025-06')
            ->first();

        $this->assertNotNull($invoice);
        $this->assertEquals(120.00, (float) $invoice->total_amount);
    }

    #[Test]
    public function mixed_customer_bills_only_credit_items()
    {
        $this->deliveredForMonth('prepaid', true);  // excluded
        $this->deliveredForMonth('postpaid', true); // 60

        $this->postJson('/api/v1/invoices/generate-monthly', [
            'customer_id' => $this->customer->id,
            'month' => '2025-06',
        ])->assertStatus(201);

        $invoice = DB::table('invoices')
            ->where('customer_id', $this->customer->id)
            ->where('invoice_month', '2025-06')
            ->first();

        $this->assertNotNull($invoice);
        $this->assertEquals(60.00, (float) $invoice->total_amount);

        // Only the postpaid delivery appears as a line item.
        $itemCount = DB::table('invoice_items')->where('invoice_id', $invoice->id)->count();
        $this->assertEquals(1, $itemCount);
    }
}
