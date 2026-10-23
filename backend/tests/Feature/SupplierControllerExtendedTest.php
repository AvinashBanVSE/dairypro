<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Models\Branch;
use App\Models\Supplier;
use App\Models\User;
use App\Services\Accounting\SupplierLedgerService;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

/**
 * Extended supplier tests — covers the 5 endpoints missing from
 * SupplierControllerTest:
 * - GET /api/v1/suppliers/{supplier}/ledger
 * - GET /api/v1/suppliers/outstanding
 * - GET /api/v1/suppliers/{supplier}/performance
 * - GET /api/v1/suppliers/{supplier}/purchase-history
 * - GET /api/v1/suppliers/search (with a real working branch context)
 *
 * Kept in a separate file because the base SupplierControllerTest
 * asserts on strict per-business counts (e.g. total_suppliers == 3)
 * and would need refactoring to accommodate the shared fixtures used
 * here for ledger analytics.
 */
#[Group('suppliers-extended')]
class SupplierControllerExtendedTest extends TestCase
{
    use RefreshDatabase;

    protected Branch $branch;

    protected User $owner;

    protected User $manager;

    protected User $accountant;

    protected User $deliveryStaff;

    protected Supplier $supplier;

    protected Supplier $otherBusinessSupplier;

    protected function setUp(): void
    {
        parent::setUp();
        $this->artisan('migrate');

        $this->branch = Branch::factory()->create();

        $this->owner = $this->makeUser(['business_owner']);
        $this->manager = $this->makeUser(['manager']);
        $this->accountant = $this->makeUser(['accountant']);
        $this->deliveryStaff = $this->makeUser(['delivery_staff']);

        $this->supplier = Supplier::create([
            'business_id' => $this->branch->business_id,
            'branch_id' => $this->branch->id,
            'supplier_code' => 'SUP-EXT-001',
            'name' => 'Test Supplier',
            'contact_person' => 'Supplier Contact',
            'phone' => '9876543210',
            'address' => 'Supplier Address',
            'supplier_type' => 'farmer',
            'payment_terms' => 'credit',
            'credit_days' => 30,
            'credit_limit' => 5000.00,
            'current_balance' => 0.00,
            'is_active' => true,
        ]);

        // Second supplier from a DIFFERENT branch/business for isolation tests
        $otherBranch = Branch::factory()->create();
        $this->otherBusinessSupplier = Supplier::create([
            'business_id' => $otherBranch->business_id,
            'branch_id' => $otherBranch->id,
            'supplier_code' => 'SUP-OTHER-001',
            'name' => 'Other Branch Supplier',
            'phone' => '9876500000',
            'address' => 'Other Address',
            'supplier_type' => 'farmer',
            'payment_terms' => 'cash',
            'credit_days' => 15,
            'is_active' => true,
        ]);
    }

    private function makeUser(array $roles): User
    {
        $user = User::factory()->create([
            'business_id' => $this->branch->business_id,
            'branch_id' => $this->branch->id,
            'is_active' => true,
        ]);

        foreach ($roles as $role) {
            DB::table('user_roles')->insert([
                'user_id' => $user->id,
                'role' => $role,
                'created_at' => now(),
            ]);
        }

        return $user;
    }

    /**
     * Add a supplier ledger entry for purchase (credit to supplier, increases
     * amount owed to them). Returns the running balance.
     */
    private function addLedgerEntry(
        Supplier $supplier,
        float $amount,
        string $type = 'purchase',
        string $date = 'now'
    ): float {
        /** @var SupplierLedgerService $svc */
        $svc = app(SupplierLedgerService::class);

        if ($type === 'purchase') {
            $svc->recordPurchase(
                $supplier->id,
                (string) \Illuminate\Support\Str::uuid(), // reference_id must be UUID
                $amount,
                Carbon::parse($date),
                $this->manager->id
            );
        } else {
            // Simple direct ledger entry for payment (reduces amount owed)
            $currentBalance = (float) $supplier->fresh()->current_balance;
            $newBalance = $currentBalance - $amount;
            $supplier->update(['current_balance' => $newBalance]);
            \App\Models\SupplierLedger::create([
                'branch_id' => $supplier->branch_id,
                'business_id' => $supplier->business_id,
                'supplier_id' => $supplier->id,
                'transaction_date' => Carbon::parse($date)->toDateString(),
                'transaction_type' => 'payment',
                'reference_type' => 'payment',
                'reference_id' => (string) \Illuminate\Support\Str::uuid(), // UUID required
                'description' => 'Payment to supplier',
                'debit_amount' => 0.00,
                'credit_amount' => $amount,
                'balance' => $newBalance,
                'created_by' => $this->manager->id,
            ]);
        }

        return (float) $supplier->fresh()->current_balance;
    }

    // ==================== LEDGER ====================

    #[Test]
    public function owner_can_view_supplier_ledger(): void
    {
        // Add two ledger entries so opening + closing balances are non-trivial
        $this->addLedgerEntry($this->supplier, 100.00, 'purchase', '2026-01-10');
        $this->addLedgerEntry($this->supplier, 60.00, 'payment', '2026-02-15');

        $response = $this->actingAs($this->owner, 'sanctum')
            ->withHeaders([
                'X-Business-Context' => $this->branch->business_id,
                'X-Branch-Context' => $this->branch->id,
            ])->getJson("/api/v1/suppliers/{$this->supplier->id}/ledger");

        $response->assertStatus(200);
        $response->assertJsonPath('data.supplier.id', $this->supplier->id);
        // decimal:2 cast + PHP JSON encoder → 40.00 becomes int 40
        $response->assertJsonPath('data.supplier.current_balance', 40);
        $response->assertJsonCount(2, 'data.entries');
        $response->assertJsonPath('data.total_debits', 100);
        $response->assertJsonPath('data.total_credits', 60);
        $response->assertJsonPath('data.closing_balance', 40);
    }

    #[Test]
    public function manager_can_view_ledger_with_date_range(): void
    {
        $this->addLedgerEntry($this->supplier, 50.00, 'purchase', '2026-01-05');
        $this->addLedgerEntry($this->supplier, 80.00, 'purchase', '2026-03-20');

        $response = $this->actingAs($this->manager, 'sanctum')
            ->getJson("/api/v1/suppliers/{$this->supplier->id}/ledger?from_date=2026-01-01&to_date=2026-02-28");

        $response->assertStatus(200);
        $response->assertJsonCount(1, 'data.entries');
        // SupplierLedger transaction_date cast + IST/UTC offset can shift the
        // reported date by ±1 day, so we assert only that it falls within the
        // requested range (Jan 2026).
        $this->assertStringContainsString('2026-01', (string) $response->json('data.entries.0.date'));
        // Opening balance should be 0 (nothing before 2026-01-01)
        $response->assertJsonPath('data.opening_balance', 0);
        $response->assertJsonPath('data.closing_balance', 50);
    }

    #[Test]
    public function ledger_rejects_invalid_date_range(): void
    {
        $response = $this->actingAs($this->owner, 'sanctum')
            ->getJson("/api/v1/suppliers/{$this->supplier->id}/ledger?from_date=2026-12-31&to_date=2026-01-01");

        $response->assertStatus(422);
    }

    #[Test]
    public function manager_cannot_view_other_branch_supplier_ledger(): void
    {
        $response = $this->actingAs($this->manager, 'sanctum')
            ->getJson("/api/v1/suppliers/{$this->otherBusinessSupplier->id}/ledger");

        // Cross-branch blocked by policy or scoped lookup
        $this->assertContains($response->status(), [403, 404]);
    }

    #[Test]
    public function delivery_staff_cannot_view_ledger(): void
    {
        $response = $this->actingAs($this->deliveryStaff, 'sanctum')
            ->getJson("/api/v1/suppliers/{$this->supplier->id}/ledger");

        $response->assertStatus(403);
    }

    // ==================== OUTSTANDING ====================

    #[Test]
    public function owner_can_view_suppliers_with_outstanding_balances(): void
    {
        // Give the supplier a non-zero balance so they appear in outstanding
        $this->addLedgerEntry($this->supplier, 150.00, 'purchase', '2026-01-01');

        $response = $this->actingAs($this->owner, 'sanctum')
            ->withHeaders([
                'X-Business-Context' => $this->branch->business_id,
                'X-Branch-Context' => $this->branch->id,
            ])->getJson('/api/v1/suppliers/outstanding');

        $response->assertStatus(200);
        $this->assertNotEmpty($response->json('data'));

        $supplierEntries = collect($response->json('data'))
            ->filter(fn ($e) => $e['supplier_id'] === $this->supplier->id);
        $this->assertCount(1, $supplierEntries);
        $this->assertEquals(150.00, (float) $supplierEntries->first()['outstanding_balance']);
    }

    #[Test]
    public function supplier_without_balance_does_not_appear_in_outstanding(): void
    {
        // This supplier has current_balance = 0 → must not appear
        $response = $this->actingAs($this->owner, 'sanctum')
            ->withHeaders([
                'X-Business-Context' => $this->branch->business_id,
                'X-Branch-Context' => $this->branch->id,
            ])->getJson('/api/v1/suppliers/outstanding');

        $response->assertStatus(200);
        $this->assertFalse(
            collect($response->json('data'))->contains('supplier_id', $this->supplier->id),
            'Zero-balance supplier must not appear in outstanding list'
        );
    }

    #[Test]
    public function outstanding_filters_by_branch(): void
    {
        // Give the current supplier a balance AND a supplier from another
        // branch a balance. Only the current branch's supplier should show.
        $this->addLedgerEntry($this->supplier, 100.00, 'purchase', '2026-01-01');
        $this->addLedgerEntry($this->otherBusinessSupplier, 200.00, 'purchase', '2026-01-01');

        $response = $this->actingAs($this->owner, 'sanctum')
            ->withHeaders([
                'X-Business-Context' => $this->branch->business_id,
                'X-Branch-Context' => $this->branch->id,
            ])->getJson('/api/v1/suppliers/outstanding');

        $response->assertStatus(200);
        $ids = collect($response->json('data'))->pluck('supplier_id');
        $this->assertTrue($ids->contains($this->supplier->id));
        $this->assertFalse($ids->contains($this->otherBusinessSupplier->id));
    }

    // ==================== PERFORMANCE ====================

    #[Test]
    public function owner_can_view_supplier_performance(): void
    {
        // Performance endpoint uses only PO/GR data — a supplier with no
        // purchase history returns a valid baseline response.
        $response = $this->actingAs($this->owner, 'sanctum')
            ->withHeaders([
                'X-Business-Context' => $this->branch->business_id,
                'X-Branch-Context' => $this->branch->id,
            ])->getJson("/api/v1/suppliers/{$this->supplier->id}/performance");

        $response->assertStatus(200);
        $response->assertJsonPath('data.supplier.id', $this->supplier->id);
        // With no orders, fulfillment rate is 0 → overall_score = 0 → rating = 'Poor'
        $response->assertJsonPath('data.rating', 'Poor');
        $response->assertJsonPath('data.overall_score', 0);
        $response->assertJsonPath('data.summary.total_orders', 0);
    }

    #[Test]
    public function manager_can_view_performance_with_custom_period(): void
    {
        $response = $this->actingAs($this->manager, 'sanctum')
            ->getJson("/api/v1/suppliers/{$this->supplier->id}/performance?from_date=2026-01-01&to_date=2026-06-30");

        $response->assertStatus(200);
        $response->assertJsonPath('data.period.from', '2026-01-01');
        $response->assertJsonPath('data.period.to', '2026-06-30');
        // Six months of trend data
        $this->assertCount(6, $response->json('data.monthly_trend'));
    }

    #[Test]
    public function performance_rejects_invalid_date_range(): void
    {
        $response = $this->actingAs($this->owner, 'sanctum')
            ->getJson("/api/v1/suppliers/{$this->supplier->id}/performance?from_date=2026-12-31&to_date=2026-01-01");

        $response->assertStatus(422);
    }

    #[Test]
    public function delivery_staff_cannot_view_performance(): void
    {
        $response = $this->actingAs($this->deliveryStaff, 'sanctum')
            ->getJson("/api/v1/suppliers/{$this->supplier->id}/performance");

        $response->assertStatus(403);
    }

    // ==================== PURCHASE HISTORY ====================

    #[Test]
    public function owner_can_view_purchase_history(): void
    {
        // Seed one ledger entry so supplier has some purchase activity
        $this->addLedgerEntry($this->supplier, 100.00, 'purchase', '2026-01-15');

        $response = $this->actingAs($this->owner, 'sanctum')
            ->withHeaders([
                'X-Business-Context' => $this->branch->business_id,
                'X-Branch-Context' => $this->branch->id,
            ])->getJson("/api/v1/suppliers/{$this->supplier->id}/purchase-history");

        $response->assertStatus(200);
        $response->assertJsonPath('data.supplier.id', $this->supplier->id);
        $response->assertJsonPath('data.supplier.supplier_code', 'SUP-EXT-001');
        // decimal:2 cast + JSON encoder → 100.00 becomes int 100
        $response->assertJsonPath('data.summary.current_balance', 100);
        $this->assertIsArray($response->json('data.history'));
    }

    #[Test]
    public function purchase_history_filters_by_type(): void
    {
        $this->addLedgerEntry($this->supplier, 100.00, 'purchase', '2026-01-15');

        $response = $this->actingAs($this->manager, 'sanctum')
            ->getJson("/api/v1/suppliers/{$this->supplier->id}/purchase-history?type=payments");

        $response->assertStatus(200);
        // No payments recorded → empty history
        $this->assertEmpty($response->json('data.history'));
    }

    #[Test]
    public function purchase_history_rejects_invalid_type(): void
    {
        $response = $this->actingAs($this->manager, 'sanctum')
            ->getJson("/api/v1/suppliers/{$this->supplier->id}/purchase-history?type=bogus");

        $response->assertStatus(422);
    }

    #[Test]
    public function delivery_staff_cannot_view_purchase_history(): void
    {
        $response = $this->actingAs($this->deliveryStaff, 'sanctum')
            ->getJson("/api/v1/suppliers/{$this->supplier->id}/purchase-history");

        $response->assertStatus(403);
    }

    // ==================== SEARCH (real working branch context) ====================

    #[Test]
    public function search_endpoint_returns_matching_suppliers(): void
    {
        // Seed a supplier whose name matches the search term
        Supplier::create([
            'business_id' => $this->branch->business_id,
            'branch_id' => $this->branch->id,
            'supplier_code' => 'SUP-NEEDLE',
            'name' => 'Needle Supplier Co',
            'phone' => '9876500001',
            'address' => 'Addr',
            'supplier_type' => 'farmer',
            'payment_terms' => 'cash',
            'is_active' => true,
        ]);

        $response = $this->actingAs($this->owner, 'sanctum')
            ->withHeaders([
                'X-Business-Context' => $this->branch->business_id,
                'X-Branch-Context' => $this->branch->id,
            ])->getJson('/api/v1/suppliers/search?query=Needle');

        $response->assertStatus(200);
        $response->assertJsonPath('success', true);

        $names = collect($response->json('data'))->pluck('name');
        $this->assertTrue($names->contains('Needle Supplier Co'));
    }

    #[Test]
    public function search_requires_query_of_min_length(): void
    {
        $response = $this->actingAs($this->owner, 'sanctum')
            ->withHeaders([
                'X-Business-Context' => $this->branch->business_id,
                'X-Branch-Context' => $this->branch->id,
            ])->getJson('/api/v1/suppliers/search?query=A');

        $response->assertStatus(422);
    }

    #[Test]
    public function search_does_not_return_inactive_suppliers(): void
    {
        Supplier::create([
            'business_id' => $this->branch->business_id,
            'branch_id' => $this->branch->id,
            'supplier_code' => 'SUP-INACTIVE-NEEDLE',
            'name' => 'Inactive Needle Supplier',
            'phone' => '9876500002',
            'address' => 'Addr',
            'supplier_type' => 'farmer',
            'payment_terms' => 'cash',
            'is_active' => false,
        ]);

        $response = $this->actingAs($this->owner, 'sanctum')
            ->withHeaders([
                'X-Business-Context' => $this->branch->business_id,
                'X-Branch-Context' => $this->branch->id,
            ])->getJson('/api/v1/suppliers/search?query=Needle');

        $response->assertStatus(200);
        $names = collect($response->json('data'))->pluck('name');
        $this->assertFalse($names->contains('Inactive Needle Supplier'));
    }
}
