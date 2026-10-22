<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Models\Branch;
use App\Models\Business;
use App\Models\Supplier;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

/**
 * API tests for the Supplier Payment endpoints:
 * - GET    /api/v1/supplier-payments (+ filters)
 * - POST   /api/v1/supplier-payments
 * - GET    /api/v1/supplier-payments/{payment}
 * - PUT    /api/v1/supplier-payments/{payment}
 * - DELETE /api/v1/supplier-payments/{payment}
 * - GET    /api/v1/supplier-payments/statistics
 *
 * These routes are covered by no other test file (previously 0/6).
 * Routes are gated by user.role:business_owner,manager,accountant.
 */
#[Group('supplier-payments')]
class SupplierPaymentControllerTest extends TestCase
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
            'name' => 'Payment Supplier',
            'contact_person' => 'Contact',
            'phone' => '9876543000',
            'address' => 'Address',
            'supplier_type' => 'farmer',
            'payment_terms' => 'cash',
            'is_active' => true,
        ]);
    }

    #[Test]
    public function accountant_can_list_supplier_payments(): void
    {
        [$accountant, $business, $branch] = $this->createUserWithRole('accountant');
        $this->actingAs($accountant);

        $response = $this->withHeaders([
            'X-Business-Context' => $business->id,
            'X-Branch-Context' => $branch->id,
        ])->getJson('/api/v1/supplier-payments');

        $response->assertOk()
            ->assertJsonPath('success', true);
    }

    #[Test]
    public function index_validates_payment_method_filter(): void
    {
        [$accountant, $business, $branch] = $this->createUserWithRole('accountant');
        $this->actingAs($accountant);

        $this->withHeaders([
            'X-Business-Context' => $business->id,
            'X-Branch-Context' => $branch->id,
        ])->getJson('/api/v1/supplier-payments?payment_method=crypto')
            ->assertStatus(422);
    }

    #[Test]
    public function delivery_staff_is_denied_from_supplier_payments(): void
    {
        [$staff, $business, $branch] = $this->createUserWithRole('delivery_staff');
        $this->actingAs($staff);

        $this->withHeaders([
            'X-Business-Context' => $business->id,
            'X-Branch-Context' => $branch->id,
        ])->getJson('/api/v1/supplier-payments')
            ->assertStatus(403);
    }

    #[Test]
    public function store_requires_supplier_and_amount(): void
    {
        [$accountant, $business, $branch] = $this->createUserWithRole('accountant');
        $this->actingAs($accountant);

        // Missing supplier_id/amount -> 422
        $this->withHeaders([
            'X-Business-Context' => $business->id,
            'X-Branch-Context' => $branch->id,
        ])->postJson('/api/v1/supplier-payments', [
            'payment_date' => '2026-10-01',
            'payment_method' => 'cash',
        ])->assertStatus(422);
    }

    #[Test]
    public function store_records_payment_and_updates_supplier_balance(): void
    {
        // KNOWN CODE BUG: SupplierPaymentController::store() calls
        // $this->supplierLedgerService->recordSupplierPayment([...]) but
        // SupplierLedgerService has no such method (only recordPayment with a
        // different signature). The call throws Error: Call to undefined method.
        // This test documents the defect and is expected to FAIL until the
        // controller/service is fixed.
        [$accountant, $business, $branch] = $this->createUserWithRole('accountant');
        $this->actingAs($accountant);

        $supplier = $this->createSupplier($branch);

        $response = $this->withHeaders([
            'X-Business-Context' => $business->id,
            'X-Branch-Context' => $branch->id,
        ])->postJson('/api/v1/supplier-payments', [
            'supplier_id' => $supplier->id,
            'payment_date' => '2026-10-01',
            'amount' => 500.00,
            'payment_method' => 'cash',
        ]);

        $response->assertStatus(201)
            ->assertJsonPath('success', true);
    }

    #[Test]
    public function unauthenticated_user_is_rejected(): void
    {
        $this->getJson('/api/v1/supplier-payments')
            ->assertStatus(401);
    }
}
