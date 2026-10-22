<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Models\Branch;
use App\Models\Business;
use App\Models\Supplier;
use App\Models\SupplierMonthlyPayment;
use App\Models\SupplierMonthlyStatement;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

/**
 * API tests for the Supplier Monthly Payment endpoints:
 * - GET  /api/v1/supplier-monthly/payments (+ filters)
 * - POST /api/v1/supplier-monthly/payments
 * - GET  /api/v1/supplier-monthly/payments/{payment}
 * - GET  /api/v1/supplier-monthly/payments/statement/{statementId}
 * - GET  /api/v1/supplier-monthly/payments/supplier/{supplierId}
 *
 * These routes are covered by no other test file (previously 0/5).
 */
#[Group('supplier-monthly-payments')]
class SupplierMonthlyPaymentControllerTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->artisan('migrate');
    }

    private function createUserWithRole(string $role): array
    {
        $business = Business::factory()->create();
        $branch = Branch::factory()->create(['business_id' => $business->id]);

        $user = User::factory()->create([
            'business_id' => $business->id,
            'branch_id' => $branch->id,
            'is_active' => true,
        ]);

        DB::table('user_roles')->insert([
            'user_id' => $user->id,
            'role' => $role,
            'created_at' => now(),
        ]);

        return [$user, $business, $branch];
    }

    private function createSupplier(Branch $branch): Supplier
    {
        return Supplier::create([
            'business_id' => $branch->business_id,
            'branch_id' => $branch->id,
            'supplier_code' => 'SUP-'.strtoupper(uniqid()),
            'name' => 'Monthly Payment Supplier',
            'contact_person' => 'Contact',
            'phone' => '9876543111',
            'address' => 'Address',
            'supplier_type' => 'farmer',
            'payment_terms' => 'credit',
            'is_active' => true,
        ]);
    }

    private function createStatement(Branch $branch, Supplier $supplier): SupplierMonthlyStatement
    {
        return SupplierMonthlyStatement::create([
            'business_id' => $branch->business_id,
            'branch_id' => $branch->id,
            'supplier_id' => $supplier->id,
            'statement_number' => 'STM-'.strtoupper(uniqid()),
            'statement_month' => '2026-10',
            'statement_date' => '2026-10-01',
            'period_start' => '2026-10-01',
            'period_end' => '2026-10-31',
            'opening_balance' => 0,
            'total_purchases' => 1000,
            'total_payments' => 0,
            'total_adjustments' => 0,
            'closing_balance' => 1000,
            'status' => 'generated',
            'generated_at' => now(),
            'created_by' => auth()->id(),
        ]);
    }

    #[Test]
    public function manager_can_list_monthly_payments(): void
    {
        [$manager, $business, $branch] = $this->createUserWithRole('manager');
        $this->actingAs($manager);

        $response = $this->withHeaders([
            'X-Business-Context' => $business->id,
            'X-Branch-Context' => $branch->id,
        ])->getJson('/api/v1/supplier-monthly/payments');

        $response->assertOk()
            ->assertJsonPath('success', true);
    }

    #[Test]
    public function counter_staff_is_denied_from_monthly_payments(): void
    {
        // KNOWN CODE BUG: the supplier-monthly routes sit in the generic
        // protected group (no user.role gate) and index() never calls
        // $this->authorize(...). SupplierMonthlyPaymentPolicy::viewAny denies
        // counter_staff, but it is never enforced → counter staff (a
        // non-financial role) can read monthly payment data. Expected to FAIL
        // until authorization is enforced.
        [$staff, $business, $branch] = $this->createUserWithRole('counter_staff');
        $this->actingAs($staff);

        $this->withHeaders([
            'X-Business-Context' => $business->id,
            'X-Branch-Context' => $branch->id,
        ])->getJson('/api/v1/supplier-monthly/payments')
            ->assertStatus(403);
    }

    #[Test]
    public function store_rejects_invalid_payment_method(): void
    {
        [$accountant, $business, $branch] = $this->createUserWithRole('accountant');
        $this->actingAs($accountant);

        $supplier = $this->createSupplier($branch);
        $statement = $this->createStatement($branch, $supplier);

        $this->withHeaders([
            'X-Business-Context' => $business->id,
            'X-Branch-Context' => $branch->id,
        ])->postJson('/api/v1/supplier-monthly/payments', [
            'statement_id' => $statement->id,
            'amount' => 100,
            'payment_method' => 'gold',
            'payment_date' => '2026-10-05',
        ])->assertStatus(422);
    }

    #[Test]
    public function store_records_monthly_payment_and_updates_statement(): void
    {
        [$accountant, $business, $branch] = $this->createUserWithRole('accountant');
        $this->actingAs($accountant);

        $supplier = $this->createSupplier($branch);
        $statement = $this->createStatement($branch, $supplier);

        $response = $this->withHeaders([
            'X-Business-Context' => $business->id,
            'X-Branch-Context' => $branch->id,
        ])->postJson('/api/v1/supplier-monthly/payments', [
            'statement_id' => $statement->id,
            'amount' => 400,
            'payment_method' => 'cash',
            'payment_date' => '2026-10-05',
        ]);

        $response->assertStatus(201)
            ->assertJsonPath('success', true)
            ->assertJsonPath('data.amount', 400)
            ->assertJsonPath('data.payment_method', 'cash');

        $statement->refresh();
        $this->assertSame(400.0, (float) $statement->total_payments);
        $this->assertSame(600.0, (float) $statement->closing_balance);
    }

    #[Test]
    public function store_with_unknown_statement_returns_error(): void
    {
        [$accountant, $business, $branch] = $this->createUserWithRole('accountant');
        $this->actingAs($accountant);

        $this->withHeaders([
            'X-Business-Context' => $business->id,
            'X-Branch-Context' => $branch->id,
        ])->postJson('/api/v1/supplier-monthly/payments', [
            'statement_id' => '00000000-0000-7000-8000-000000000000',
            'amount' => 100,
            'payment_method' => 'cash',
            'payment_date' => '2026-10-05',
        ])->assertStatus(422); // exists: validation rejects before service call
    }

    #[Test]
    public function statement_payments_endpoint_verifies_branch_scope(): void
    {
        [$manager, $business, $branch] = $this->createUserWithRole('manager');
        $this->actingAs($manager);

        $supplier = $this->createSupplier($branch);
        $statement = $this->createStatement($branch, $supplier);

        // Payment belongs to the statement in the same branch
        $payment = SupplierMonthlyPayment::create([
            'business_id' => $business->id,
            'branch_id' => $branch->id,
            'supplier_id' => $supplier->id,
            'statement_id' => $statement->id,
            'payment_number' => 'PAY-'.strtoupper(uniqid()),
            'payment_date' => '2026-10-05',
            'amount' => 100,
            'payment_method' => 'cash',
            'recorded_by' => auth()->id(),
        ]);

        $response = $this->withHeaders([
            'X-Business-Context' => $business->id,
            'X-Branch-Context' => $branch->id,
        ])->getJson("/api/v1/supplier-monthly/payments/statement/{$statement->id}");

        $response->assertOk()
            ->assertJsonPath('success', true);

        $ids = collect($response->json('data'))->pluck('id');
        $this->assertTrue($ids->contains($payment->id));
    }

    #[Test]
    public function statement_payments_unknown_statement_returns_404(): void
    {
        [$manager, $business, $branch] = $this->createUserWithRole('manager');
        $this->actingAs($manager);

        $this->withHeaders([
            'X-Business-Context' => $business->id,
            'X-Branch-Context' => $branch->id,
        ])->getJson('/api/v1/supplier-monthly/payments/statement/00000000-0000-7000-8000-000000000000')
            ->assertStatus(404);
    }

    #[Test]
    public function supplier_payments_endpoint_filters_by_supplier(): void
    {
        [$manager, $business, $branch] = $this->createUserWithRole('manager');
        $this->actingAs($manager);

        $supplier = $this->createSupplier($branch);
        $statement = $this->createStatement($branch, $supplier);

        SupplierMonthlyPayment::create([
            'business_id' => $business->id,
            'branch_id' => $branch->id,
            'supplier_id' => $supplier->id,
            'statement_id' => $statement->id,
            'payment_number' => 'PAY-'.strtoupper(uniqid()),
            'payment_date' => '2026-10-05',
            'amount' => 250,
            'payment_method' => 'upi',
            'recorded_by' => auth()->id(),
        ]);

        $response = $this->withHeaders([
            'X-Business-Context' => $business->id,
            'X-Branch-Context' => $branch->id,
        ])->getJson("/api/v1/supplier-monthly/payments/supplier/{$supplier->id}");

        $response->assertOk()
            ->assertJsonPath('success', true)
            ->assertJsonCount(1, 'data.data');
    }
}
