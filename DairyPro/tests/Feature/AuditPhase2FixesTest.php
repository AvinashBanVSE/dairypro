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
 * Regression tests for Phase 2 audit fixes:
 * - N1: mobile delivery completion now records the customer ledger entry
 * - H1/M4: payments are cross-checked (customer <-> invoice <-> branch)
 * - H4: invoice payment locking + overpayment guard
 */
#[Group('audit-fixes')]
#[Group('phase2')]
class AuditPhase2FixesTest extends TestCase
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

    /**
     * Create a delivered invoice for the given customer (total from deliveries).
     */
    private function generateInvoice(Customer $customer, string $month = '2025-06'): string
    {
        $this->actingAsUser($this->manager);

        $response = $this->postJson('/api/v1/invoices/generate-monthly', [
            'customer_id' => $customer->id,
            'month' => $month,
        ]);

        $response->assertStatus(201);

        return $response->json('data.id');
    }

    #[Test]
    public function mobile_delivery_creates_ledger_entry_for_postpaid()
    {
        $subscription = $this->createSubscription($this->customer, $this->product, [
            'billing_type' => 'postpaid',
        ]);

        $delivery = $this->createDelivery($this->customer, $this->product, [
            'subscription_id' => $subscription->id,
            'unit_price' => 60.00,
            'total_amount' => 60.00,
            'delivery_date' => Carbon::today()->toDateString(),
            'delivery_slot' => 'morning',
            'status' => 'assigned',
            'assigned_to' => $this->deliveryStaff->id,
        ]);

        $this->actingAsUser($this->deliveryStaff);

        $response = $this->putJson("/api/v1/mobile/deliveries/{$delivery->id}/update-status", [
            'status' => 'delivered',
            'gps_latitude' => 19.0760,
            'gps_longitude' => 72.8777,
            'gps_captured' => true,
        ]);

        $response->assertStatus(200);

        // N1: the ledger entry must exist (previously missing on the mobile path).
        $this->assertDatabaseHas('customer_ledger', [
            'customer_id' => $this->customer->id,
            'reference_type' => 'delivery',
            'reference_id' => $delivery->id,
            'transaction_type' => 'delivery',
            'debit_amount' => 60.00,
        ]);

        // Balance must now reflect the postpaid delivery debit.
        $this->customer->refresh();
        $this->assertEquals(60.00, (float) $this->customer->current_balance);
    }

    #[Test]
    public function mobile_delivery_does_not_create_ledger_entry_for_pay_per_parcel()
    {
        $subscription = $this->createSubscription($this->customer, $this->product, [
            'billing_type' => 'pay_per_parcel',
        ]);

        $delivery = $this->createDelivery($this->customer, $this->product, [
            'subscription_id' => $subscription->id,
            'unit_price' => 60.00,
            'total_amount' => 60.00,
            'delivery_date' => Carbon::today()->toDateString(),
            'delivery_slot' => 'morning',
            'status' => 'assigned',
            'assigned_to' => $this->deliveryStaff->id,
        ]);

        $this->actingAsUser($this->deliveryStaff);

        $this->putJson("/api/v1/mobile/deliveries/{$delivery->id}/update-status", [
            'status' => 'delivered',
        ])->assertStatus(200);

        // Canonical rule: pay_per_parcel is already paid at delivery -> no ledger entry.
        $this->assertDatabaseMissing('customer_ledger', [
            'customer_id' => $this->customer->id,
            'reference_type' => 'delivery',
            'reference_id' => $delivery->id,
        ]);
    }

    #[Test]
    public function payment_cannot_be_applied_to_another_customers_invoice()
    {
        // Customer B's invoice must not be payable with a payment recorded for customer A.
        $customerB = $this->createCustomer($this->branch, ['phone' => '9876543299']);

        Delivery::create([
            'customer_id' => $customerB->id,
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

        $invoiceB = $this->generateInvoice($customerB);

        $this->actingAsUser($this->manager);

        $response = $this->postJson('/api/v1/payments', [
            'customer_id' => $this->customer->id, // customer A
            'amount' => 60.00,
            'payment_method' => 'cash',
            'invoice_id' => $invoiceB,            // invoice of customer B
        ]);

        $response->assertStatus(403);

        // Customer B's invoice must remain untouched.
        $invoiceBRecord = DB::table('invoices')->where('id', $invoiceB)->first();
        $this->assertEquals(0.00, (float) $invoiceBRecord->paid_amount);
        $this->assertEquals(60.00, (float) $invoiceBRecord->balance);
    }

    #[Test]
    public function payment_cannot_be_recorded_for_customer_of_another_branch()
    {
        $branch2 = $this->createBranch();
        $customer2 = $this->createCustomer($branch2, ['phone' => '9876543288']);

        $this->actingAsUser($this->manager); // branch context = branch 1

        $response = $this->postJson('/api/v1/payments', [
            'customer_id' => $customer2->id,
            'amount' => 100.00,
            'payment_method' => 'cash',
        ]);

        $response->assertStatus(403);
    }

    #[Test]
    public function payment_cannot_overpay_an_invoice()
    {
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

        $invoiceId = $this->generateInvoice($this->customer);

        $this->actingAsUser($this->manager);

        // Overpayment: 100 > balance 60 -> rejected with 400.
        $this->postJson('/api/v1/payments', [
            'customer_id' => $this->customer->id,
            'amount' => 100.00,
            'payment_method' => 'cash',
            'invoice_id' => $invoiceId,
        ])->assertStatus(400);

        $invoice = DB::table('invoices')->where('id', $invoiceId)->first();
        $this->assertEquals(0.00, (float) $invoice->paid_amount);
        $this->assertEquals(60.00, (float) $invoice->balance);
        $this->assertEquals('draft', $invoice->status);
    }

    #[Test]
    public function sequential_payments_accumulate_until_balance_is_settled()
    {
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

        $invoiceId = $this->generateInvoice($this->customer);

        $this->actingAsUser($this->manager);

        // First partial payment: 40 of 60.
        $this->postJson('/api/v1/payments', [
            'customer_id' => $this->customer->id,
            'amount' => 40.00,
            'payment_method' => 'cash',
            'invoice_id' => $invoiceId,
        ])->assertStatus(201);

        $invoice = DB::table('invoices')->where('id', $invoiceId)->first();
        $this->assertEquals(40.00, (float) $invoice->paid_amount);
        $this->assertEquals(20.00, (float) $invoice->balance);

        // Second payment of 30 would overpay (balance is 20) -> rejected.
        $this->postJson('/api/v1/payments', [
            'customer_id' => $this->customer->id,
            'amount' => 30.00,
            'payment_method' => 'cash',
            'invoice_id' => $invoiceId,
        ])->assertStatus(400);

        // Settle the remaining 20.
        $this->postJson('/api/v1/payments', [
            'customer_id' => $this->customer->id,
            'amount' => 20.00,
            'payment_method' => 'cash',
            'invoice_id' => $invoiceId,
        ])->assertStatus(201);

        $invoice = DB::table('invoices')->where('id', $invoiceId)->first();
        $this->assertEquals(60.00, (float) $invoice->paid_amount);
        $this->assertEquals(0.00, (float) $invoice->balance);
        $this->assertEquals('paid', $invoice->status);
    }
}
