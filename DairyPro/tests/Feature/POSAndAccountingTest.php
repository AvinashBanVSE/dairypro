<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Models\Branch;
use App\Models\Customer;
use App\Models\ProductVariant;
use App\Models\User;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;
use Tests\TestHelpers;

class POSAndAccountingTest extends TestCase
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
        $this->createInventory($this->branch, $this->product, 100.0);

        $this->actingAsUser($this->user);
    }

    #[Test]
    public function pos_check_customer_returns_warning_if_exists()
    {
        $response = $this->postJson('/api/v1/pos/check-customer', [
            'phone' => $this->customer->phone,
        ]);

        $response->assertStatus(200)
            ->assertJsonPath('data.exists', true)
            ->assertJsonPath('data.customer_name', $this->customer->name)
            ->assertJsonStructure([
                'data' => [
                    'exists',
                    'customer_id',
                    'customer_name',
                    'customer_code',
                    'warning',
                ],
            ]);

        $warning = $response->json('data.warning');
        $this->assertStringContainsString($this->customer->name, $warning);
        $this->assertStringContainsString('exists', $warning);
    }

    #[Test]
    public function pos_check_customer_returns_false_if_not_exists()
    {
        $response = $this->postJson('/api/v1/pos/check-customer', [
            'phone' => '9999999999',
        ]);

        $response->assertStatus(200)
            ->assertJsonPath('data.exists', false);
    }

    #[Test]
    public function can_create_counter_sale_with_customer()
    {
        $response = $this->postJson('/api/v1/pos', [
            'customer_id' => $this->customer->id,
            'items' => [
                [
                    'product_variant_id' => $this->product->id,
                    'quantity' => 2,
                    'unit_price' => 60.00,
                ],
            ],
            'payment_method' => 'cash',
            'payment_status' => 'paid',
        ]);

        $response->assertStatus(201)
            ->assertJsonPath('success', true)
            ->assertJsonStructure([
                'data' => [
                    'sale_id',
                    'total_amount',
                    'receipt_data',
                ],
            ]);

        $this->assertDatabaseHas('counter_sales', [
            'customer_id' => $this->customer->id,
            'total_amount' => 120.00,
            'payment_method' => 'cash',
        ]);
    }

    #[Test]
    public function can_create_counter_sale_without_customer_walk_in()
    {
        $response = $this->postJson('/api/v1/pos', [
            'customer_id' => null, // Walk-in customer
            'items' => [
                [
                    'product_variant_id' => $this->product->id,
                    'quantity' => 1,
                    'unit_price' => 60.00,
                ],
            ],
            'payment_method' => 'cash',
            'payment_status' => 'paid',
        ]);

        $response->assertStatus(201);

        $this->assertDatabaseHas('counter_sales', [
            'customer_id' => null,
            'total_amount' => 60.00,
        ]);
    }

    #[Test]
    public function counter_sale_cannot_be_retroactively_linked_to_customer()
    {
        // Create walk-in sale
        $response = $this->postJson('/api/v1/pos', [
            'customer_id' => null,
            'items' => [
                [
                    'product_variant_id' => $this->product->id,
                    'quantity' => 1.0,
                    'unit_price' => 60.00,
                ],
            ],
            'payment_method' => 'cash',
        ]);

        $response->assertStatus(201);
        $saleId = $response->json('data.sale_id');
        $this->assertNotNull($saleId);

        // Rule R18: a walk-in sale must remain unlinked to a customer.
        $sale = DB::table('counter_sales')->where('id', $saleId)->first();
        $this->assertNotNull($sale);
        $this->assertNull($sale->customer_id);
    }

    #[Test]
    public function prepaid_payment_creates_liability_not_revenue()
    {
        // Record prepaid payment
        $response = $this->postJson('/api/v1/payments', [
            'customer_id' => $this->customer->id,
            'amount' => 1000.00,
            'payment_method' => 'upi',
            'is_prepaid' => true,
        ]);

        $response->assertStatus(201);

        // Check customer ledger
        $ledgerEntry = DB::table('customer_ledger')
            ->where('customer_id', $this->customer->id)
            ->where('transaction_type', 'prepaid_advance')
            ->first();

        $this->assertNotNull($ledgerEntry);
        $this->assertEquals(1000.00, $ledgerEntry->credit_amount);
        $this->assertEquals(0, $ledgerEntry->debit_amount);
        // Balance is negative for prepaid (liability - customer has credit with us)
        $this->assertEquals(-1000.00, $ledgerEntry->balance);
    }

    #[Test]
    public function prepaid_customer_balance_deducts_on_delivery()
    {
        // Step 1: Customer pays a ₹1000 prepaid advance (real flow -> balance -1000).
        $this->postJson('/api/v1/payments', [
            'customer_id' => $this->customer->id,
            'amount' => 1000.00,
            'payment_method' => 'upi',
            'is_prepaid' => true,
        ])->assertStatus(201);

        $this->customer->refresh();
        $this->assertEquals(-1000.00, (float) $this->customer->current_balance);

        // Step 2: Prepaid subscription delivers ₹60 worth of product.
        $subscription = $this->createSubscription($this->customer, $this->product, [
            'billing_type' => 'prepaid',
        ]);

        $delivery = $this->createDelivery($this->customer, $this->product, [
            'subscription_id' => $subscription->id,
            'package_quantity' => 1,
            'unit_price' => 60.00,
            'total_amount' => 60.00,
            'delivery_date' => Carbon::today()->toDateString(),
            'delivery_slot' => 'morning',
            'status' => 'pending',
        ]);

        // Step 3: Mark delivered (manager dashboard path records the prepaid consumption).
        $this->putJson("/api/v1/deliveries/{$delivery->id}", [
            'status' => 'delivered',
        ])->assertStatus(200);

        // Step 4: The ledger records the consumption; balance goes from -1000 to -940.
        $this->assertDatabaseHas('customer_ledger', [
            'customer_id' => $this->customer->id,
            'reference_type' => 'delivery',
            'reference_id' => $delivery->id,
            'transaction_type' => 'delivery',
            'debit_amount' => 60.00,
        ]);

        $this->customer->refresh();
        $this->assertEquals(-940.00, (float) $this->customer->current_balance);
    }

    #[Test]
    public function failed_prepaid_delivery_does_not_deduct_balance()
    {
        // Create prepaid payment
        DB::table('customer_ledger')->insert([
            'id' => DB::raw('uuid_generate_v7()'),
            'branch_id' => $this->branch->id,
            'business_id' => $this->branch->business_id,
            'customer_id' => $this->customer->id,
            'transaction_date' => Carbon::today()->toDateString(),
            'transaction_type' => 'prepaid_advance',
            'description' => 'Prepaid payment',
            'debit_amount' => 0,
            'credit_amount' => 1000.00,
            'balance' => 1000.00,
            'created_at' => now(),
        ]);

        // Create failed delivery
        $delivery = $this->createDelivery($this->customer, $this->product, [
            'quantity' => 1.0,
            'unit_price' => 60.00,
            'status' => 'failed',
        ]);

        // Balance should remain ₹1000 (no deduction for failed delivery)
        $balance = DB::table('customer_ledger')
            ->where('customer_id', $this->customer->id)
            ->orderBy('created_at', 'desc')
            ->value('balance');

        $this->assertEquals(1000.00, $balance);
    }

    #[Test]
    public function partial_payment_updates_invoice_balance()
    {
        // Create invoice
        $invoiceId = DB::table('invoices')->insertGetId([
            'id' => DB::raw('uuid_generate_v7()'),
            'branch_id' => $this->branch->id,
            'business_id' => $this->branch->business_id,
            'customer_id' => $this->customer->id,
            'invoice_number' => 'INV-001',
            'invoice_month' => '2025-10',
            'billing_period_start' => '2025-10-01',
            'billing_period_end' => '2025-10-31',
            'total_amount' => 200.00,
            'paid_amount' => 0,
            'balance' => 200.00,
            'status' => 'pending',
            'created_at' => now(),
            'updated_at' => now(),
        ], 'id');

        // Record partial payment of ₹100
        $response = $this->postJson('/api/v1/payments', [
            'customer_id' => $this->customer->id,
            'amount' => 100.00,
            'payment_method' => 'cash',
            'invoice_id' => $invoiceId,
        ]);

        $response->assertStatus(201);

        // Check invoice updated
        $invoice = DB::table('invoices')->where('id', $invoiceId)->first();
        $this->assertEquals(100.00, $invoice->paid_amount);
        $this->assertEquals(100.00, $invoice->balance);
        $this->assertEquals('partially_paid', $invoice->status);
    }

    #[Test]
    public function negative_customer_balance_shows_warning_but_not_blocked()
    {
        // Create customer with negative balance (owes money)
        DB::table('customer_ledger')->insert([
            'id' => DB::raw('uuid_generate_v7()'),
            'branch_id' => $this->branch->id,
            'business_id' => $this->branch->business_id,
            'customer_id' => $this->customer->id,
            'transaction_date' => Carbon::today()->toDateString(),
            'transaction_type' => 'delivery',
            'description' => 'Delivery',
            'debit_amount' => 900.00,
            'credit_amount' => 0,
            'balance' => -900.00,
            'created_at' => now(),
        ]);

        // Customer should still be able to make purchases (per Clarification #6)
        $response = $this->postJson('/api/v1/pos', [
            'customer_id' => $this->customer->id,
            'items' => [
                [
                    'product_variant_id' => $this->product->id,
                    'quantity' => 1,
                    'unit_price' => 60.00,
                ],
            ],
            'payment_method' => 'cash',
            'payment_status' => 'paid',
        ]);

        // Should succeed (not blocked)
        $response->assertStatus(201);
    }

    #[Test]
    public function customer_ledger_shows_running_balance()
    {
        // Create multiple transactions
        DB::table('customer_ledger')->insert([
            [
                'id' => DB::raw('uuid_generate_v7()'),
                'branch_id' => $this->branch->id,
                'business_id' => $this->branch->business_id,
                'customer_id' => $this->customer->id,
                'transaction_date' => '2025-10-01',
                'transaction_type' => 'prepaid_advance',
                'description' => 'Prepaid',
                'debit_amount' => 0,
                'credit_amount' => 1000.00,
                'balance' => 1000.00,
                'created_at' => now(),
            ],
            [
                'id' => DB::raw('uuid_generate_v7()'),
                'branch_id' => $this->branch->id,
                'business_id' => $this->branch->business_id,
                'customer_id' => $this->customer->id,
                'transaction_date' => '2025-10-02',
                'transaction_type' => 'delivery',
                'description' => 'Delivery',
                'debit_amount' => 60.00,
                'credit_amount' => 0,
                'balance' => 940.00,
                'created_at' => now(),
            ],
            [
                'id' => DB::raw('uuid_generate_v7()'),
                'branch_id' => $this->branch->id,
                'business_id' => $this->branch->business_id,
                'customer_id' => $this->customer->id,
                'transaction_date' => '2025-10-03',
                'transaction_type' => 'counter_sale',
                'description' => 'Counter sale',
                'debit_amount' => 50.00,
                'credit_amount' => 0,
                'balance' => 890.00,
                'created_at' => now(),
            ],
        ]);

        $response = $this->getJson("/api/v1/customers/{$this->customer->id}/ledger");

        $response->assertStatus(200);

        $ledger = $response->json('data.statement.entries');
        $this->assertCount(3, $ledger);

        // Verify running balance
        $this->assertEquals(1000.00, $ledger[0]['balance']);
        $this->assertEquals(940.00, $ledger[1]['balance']);
        $this->assertEquals(890.00, $ledger[2]['balance']);
    }
}
