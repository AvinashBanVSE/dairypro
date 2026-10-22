<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Models\Branch;
use App\Models\Business;
use App\Models\Supplier;
use App\Models\SupplierMonthlyStatement;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

/**
 * API tests for the Supplier Monthly Statement endpoints:
 * - GET  /api/v1/supplier-monthly/statements
 * - POST /api/v1/supplier-monthly/statements/generate
 * - POST /api/v1/supplier-monthly/statements/generate-all
 * - GET  /api/v1/supplier-monthly/statements/{statement}
 * - GET  /api/v1/supplier-monthly/statements/{statement}/details
 * - PUT  /api/v1/supplier-monthly/statements/{statement}/status
 * - GET  /api/v1/supplier-monthly/statements/supplier/{supplierId}
 * - GET  /api/v1/supplier-monthly/statements/branch/all
 *
 * These routes are covered by no other test file (previously 0/8).
 */
#[Group('supplier-monthly')]
class SupplierMonthlyStatementControllerTest extends TestCase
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

    private function createSupplier(Branch $branch, array $attributes = []): Supplier
    {
        return Supplier::create(array_merge([
            'business_id' => $branch->business_id,
            'branch_id' => $branch->id,
            'supplier_code' => 'SUP-'.strtoupper(uniqid()),
            'name' => 'Statement Supplier',
            'contact_person' => 'Contact',
            'phone' => '9876501234',
            'address' => 'Supplier Address',
            'supplier_type' => 'farmer',
            'payment_terms' => 'cash',
            'credit_days' => 30,
            'is_active' => true,
        ], $attributes));
    }

    private function createStatement(Supplier $supplier, Branch $branch, string $month = '2026-10'): SupplierMonthlyStatement
    {
        return SupplierMonthlyStatement::create([
            'business_id' => $branch->business_id,
            'branch_id' => $branch->id,
            'supplier_id' => $supplier->id,
            'statement_number' => 'STMT-'.strtoupper(uniqid()),
            'statement_month' => $month,
            'statement_date' => now()->toDateString(),
            'period_start' => now()->startOfMonth()->toDateString(),
            'period_end' => now()->endOfMonth()->toDateString(),
            'opening_balance' => 0,
            'total_purchases' => 500,
            'total_payments' => 0,
            'total_adjustments' => 0,
            'closing_balance' => 500,
            'status' => 'generated',
            'generated_at' => now(),
            'created_by' => auth()->id(),
        ]);
    }

    #[Test]
    public function manager_can_list_statements(): void
    {
        [$manager, $business, $branch] = $this->createUserWithRole('manager');
        $this->actingAs($manager);

        $supplier = $this->createSupplier($branch);
        $this->createStatement($supplier, $branch);

        $this->getJson('/api/v1/supplier-monthly/statements')
            ->assertStatus(200)
            ->assertJsonPath('success', true)
            ->assertJsonStructure(['data' => ['data' => []]]);
    }

    #[Test]
    public function index_validates_month_format(): void
    {
        [$manager, $business, $branch] = $this->createUserWithRole('manager');
        $this->actingAs($manager);

        $this->getJson('/api/v1/supplier-monthly/statements?month=invalid')
            ->assertStatus(422);
    }

    #[Test]
    public function counter_staff_is_denied_from_statements(): void
    {
        [$counter, $business, $branch] = $this->createUserWithRole('counter_staff');
        $this->actingAs($counter);

        // viewAny policy denies counter_staff → 403
        $this->getJson('/api/v1/supplier-monthly/statements')
            ->assertStatus(403);
    }

    #[Test]
    public function manager_can_generate_statement(): void
    {
        [$manager, $business, $branch] = $this->createUserWithRole('manager');
        $this->actingAs($manager);

        $supplier = $this->createSupplier($branch);

        $this->postJson('/api/v1/supplier-monthly/statements/generate', [
            'supplier_id' => $supplier->id,
            'month' => '2026-10',
        ])->assertStatus(201)
            ->assertJsonPath('success', true)
            ->assertJsonPath('data.statement_month', '2026-10')
            ->assertJsonPath('data.supplier.id', $supplier->id);
    }

    #[Test]
    public function generate_validates_required_fields(): void
    {
        [$manager, $business, $branch] = $this->createUserWithRole('manager');
        $this->actingAs($manager);

        $this->postJson('/api/v1/supplier-monthly/statements/generate', [])
            ->assertStatus(422);
    }

    #[Test]
    public function generate_duplicate_month_returns_error(): void
    {
        [$manager, $business, $branch] = $this->createUserWithRole('manager');
        $this->actingAs($manager);

        $supplier = $this->createSupplier($branch);
        $this->createStatement($supplier, $branch, '2026-10');

        // Statement already exists for this supplier+month → 400 error
        $this->postJson('/api/v1/supplier-monthly/statements/generate', [
            'supplier_id' => $supplier->id,
            'month' => '2026-10',
        ])->assertStatus(400)
            ->assertJsonPath('success', false);
    }

    #[Test]
    public function manager_can_generate_all_branch_statements(): void
    {
        [$manager, $business, $branch] = $this->createUserWithRole('manager');
        $this->actingAs($manager);

        $this->createSupplier($branch);
        $this->createSupplier($branch);

        $this->postJson('/api/v1/supplier-monthly/statements/generate-all', [
            'month' => '2026-10',
        ])->assertStatus(201)
            ->assertJsonPath('success', true)
            ->assertJsonPath('data.total_generated', 2);
    }

    #[Test]
    public function manager_can_view_statement(): void
    {
        [$manager, $business, $branch] = $this->createUserWithRole('manager');
        $this->actingAs($manager);

        $supplier = $this->createSupplier($branch);
        $statement = $this->createStatement($supplier, $branch);

        $this->getJson("/api/v1/supplier-monthly/statements/{$statement->id}")
            ->assertStatus(200)
            ->assertJsonPath('data.id', $statement->id);
    }

    #[Test]
    public function show_is_scoped_to_own_branch(): void
    {
        [$manager, $business, $branch] = $this->createUserWithRole('manager');
        $this->actingAs($manager);

        // Statement from another branch
        $otherBranch = Branch::factory()->create(['business_id' => $business->id]);
        $otherSupplier = $this->createSupplier($otherBranch);
        $otherStatement = $this->createStatement($otherSupplier, $otherBranch);

        // Cross-branch statement → 403 (policy) or 404 (portal scope)
        $response = $this->getJson("/api/v1/supplier-monthly/statements/{$otherStatement->id}");
        $this->assertContains($response->getStatusCode(), [403, 404]);
    }

    #[Test]
    public function manager_can_get_statement_details(): void
    {
        [$manager, $business, $branch] = $this->createUserWithRole('manager');
        $this->actingAs($manager);

        $supplier = $this->createSupplier($branch);
        $statement = $this->createStatement($supplier, $branch);

        $this->getJson("/api/v1/supplier-monthly/statements/{$statement->id}/details")
            ->assertStatus(200)
            ->assertJsonPath('success', true)
            ->assertJsonStructure(['data' => ['statement', 'transactions']]);
    }

    #[Test]
    public function manager_can_update_statement_status(): void
    {
        [$manager, $business, $branch] = $this->createUserWithRole('manager');
        $this->actingAs($manager);

        $supplier = $this->createSupplier($branch);
        $statement = $this->createStatement($supplier, $branch);

        $this->putJson("/api/v1/supplier-monthly/statements/{$statement->id}/status", [
            'status' => 'sent',
        ])->assertStatus(200)
            ->assertJsonPath('data.status', 'sent');
    }

    #[Test]
    public function update_status_rejects_invalid_status(): void
    {
        [$manager, $business, $branch] = $this->createUserWithRole('manager');
        $this->actingAs($manager);

        $supplier = $this->createSupplier($branch);
        $statement = $this->createStatement($supplier, $branch);

        $this->putJson("/api/v1/supplier-monthly/statements/{$statement->id}/status", [
            'status' => 'bogus',
        ])->assertStatus(422);
    }

    #[Test]
    public function supplier_statements_lists_for_supplier(): void
    {
        [$manager, $business, $branch] = $this->createUserWithRole('manager');
        $this->actingAs($manager);

        $supplier = $this->createSupplier($branch);
        $this->createStatement($supplier, $branch, '2026-10');
        $this->createStatement($supplier, $branch, '2026-09');

        $this->getJson("/api/v1/supplier-monthly/statements/supplier/{$supplier->id}")
            ->assertStatus(200)
            ->assertJsonPath('success', true);
    }

    #[Test]
    public function supplier_statements_unknown_supplier_returns_404(): void
    {
        [$manager, $business, $branch] = $this->createUserWithRole('manager');
        $this->actingAs($manager);

        $unknownId = '00000000-0000-7000-8000-000000000000';

        $this->getJson("/api/v1/supplier-monthly/statements/supplier/{$unknownId}")
            ->assertStatus(404);
    }

    #[Test]
    public function branch_statements_lists_for_branch(): void
    {
        [$manager, $business, $branch] = $this->createUserWithRole('manager');
        $this->actingAs($manager);

        $supplier = $this->createSupplier($branch);
        $this->createStatement($supplier, $branch);

        $this->getJson('/api/v1/supplier-monthly/statements/branch/all?month=2026-10')
            ->assertStatus(200)
            ->assertJsonPath('success', true);
    }

    #[Test]
    public function unauthenticated_request_is_rejected(): void
    {
        $this->getJson('/api/v1/supplier-monthly/statements')
            ->assertStatus(401);
    }
}