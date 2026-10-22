<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Models\Business;
use App\Models\Branch;
use App\Models\Supplier;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

/**
 * API tests for the Supplier endpoints:
 * - GET    /api/v1/suppliers (+ filters/search/pagination)
 * - POST   /api/v1/suppliers
 * - GET    /api/v1/suppliers/{supplier}
 * - PUT    /api/v1/suppliers/{supplier}
 * - DELETE /api/v1/suppliers/{supplier}
 * - GET    /api/v1/suppliers/statistics
 * - GET    /api/v1/suppliers/search
 *
 * These routes are covered by no other test file (previously 0/11).
 */
#[Group('suppliers')]
class SupplierControllerTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->artisan('migrate');
    }

    private function createBusinessOwner(): array
    {
        $business = Business::factory()->create();
        $branch = Branch::factory()->create(['business_id' => $business->id]);

        $owner = User::factory()->create([
            'business_id' => $business->id,
            'branch_id' => $branch->id,
            'is_active' => true,
        ]);

        DB::table('user_roles')->insert([
            'user_id' => $owner->id,
            'role' => 'business_owner',
            'created_at' => now(),
        ]);

        return [$owner, $business, $branch];
    }

    private function createManagerInBranch(Branch $branch): User
    {
        $manager = User::factory()->create([
            'business_id' => $branch->business_id,
            'branch_id' => $branch->id,
            'is_active' => true,
        ]);

        DB::table('user_roles')->insert([
            'user_id' => $manager->id,
            'role' => 'manager',
            'created_at' => now(),
        ]);

        return $manager;
    }

    private function createSupplier(Branch $branch, array $attributes = []): Supplier
    {
        return Supplier::create(array_merge([
            'business_id' => $branch->business_id,
            'branch_id' => $branch->id,
            'supplier_code' => 'SUP-'.strtoupper(uniqid()),
            'name' => 'Test Supplier',
            'contact_person' => 'Supplier Contact',
            'phone' => '9876543210',
            'address' => 'Supplier Address',
            'supplier_type' => 'farmer',
            'payment_terms' => 'cash',
            'credit_days' => 30,
            'is_active' => true,
        ], $attributes));
    }

    #[Test]
    public function business_owner_can_create_supplier(): void
    {
        [$owner, $business, $branch] = $this->createBusinessOwner();
        $this->actingAs($owner);

        $response = $this->withHeaders([
            'X-Business-Context' => $business->id,
            'X-Branch-Context' => $branch->id,
        ])->postJson('/api/v1/suppliers', [
            'name' => 'Dairy Farmer Raju',
            'phone' => '9876543210',
            'address' => 'Farm Road, Pune',
            'supplier_type' => 'farmer',
            'payment_terms' => 'cash',
        ]);

        $response->assertStatus(201)
            ->assertJsonPath('success', true)
            ->assertJsonPath('data.name', 'Dairy Farmer Raju')
            ->assertJsonPath('data.branch.id', $branch->id);

        $supplierId = $response->json('data.id');
        $supplier = Supplier::find($supplierId);

        $this->assertSame($business->id, $supplier->business_id);
        $this->assertSame($branch->id, $supplier->branch_id);
        // Auto-generated readable code
        $this->assertNotNull($supplier->supplier_code);
        $this->assertStringStartsWith('SUP-', $supplier->supplier_code);
    }

    #[Test]
    public function create_supplier_requires_branch_context(): void
    {
        [$owner, $business] = $this->createBusinessOwner();
        $this->actingAs($owner);

        // No branch context
        $response = $this->withHeaders([
            'X-Business-Context' => $business->id,
        ])->postJson('/api/v1/suppliers', [
            'name' => 'No Branch Supplier',
            'phone' => '9876543211',
            'address' => 'Address',
            'supplier_type' => 'farmer',
            'payment_terms' => 'cash',
        ]);

        $response->assertStatus(422)
            ->assertJsonValidationErrors('branch_context');
    }

    #[Test]
    public function supplier_code_unique_per_business(): void
    {
        [$owner, $business, $branch] = $this->createBusinessOwner();
        $this->actingAs($owner);

        // Create first supplier with explicit code
        $this->withHeaders([
            'X-Business-Context' => $business->id,
            'X-Branch-Context' => $branch->id,
        ])->postJson('/api/v1/suppliers', [
            'supplier_code' => 'SUP-UNIQUE-1',
            'name' => 'Supplier One',
            'phone' => '9876543222',
            'address' => 'Address 1',
            'supplier_type' => 'farmer',
            'payment_terms' => 'cash',
        ])->assertStatus(201);

        // Same code in same business -> rejected
        $this->withHeaders([
            'X-Business-Context' => $business->id,
            'X-Branch-Context' => $branch->id,
        ])->postJson('/api/v1/suppliers', [
            'supplier_code' => 'SUP-UNIQUE-1',
            'name' => 'Supplier Two',
            'phone' => '9876543223',
            'address' => 'Address 2',
            'supplier_type' => 'farmer',
            'payment_terms' => 'cash',
        ])->assertStatus(422);
    }

    #[Test]
    public function manager_can_create_supplier_in_own_branch(): void
    {
        [$owner, $business, $branch] = $this->createBusinessOwner();
        $manager = $this->createManagerInBranch($branch);
        $this->actingAs($manager);

        // actingAsUser-style context headers (TestHelpers adds these automatically,
        // here we add manually since we use User::factory)
        $response = $this->withHeaders([
            'X-Business-Context' => $business->id,
            'X-Branch-Context' => $branch->id,
        ])->postJson('/api/v1/suppliers', [
            'name' => 'Manager Supplier',
            'phone' => '9876543233',
            'address' => 'Manager Address',
            'supplier_type' => 'branded_company',
            'payment_terms' => 'credit',
        ]);

        $response->assertStatus(201)
            ->assertJsonPath('success', true)
            ->assertJsonPath('data.branch.id', $branch->id);
    }

    #[Test]
    public function unauthenticated_user_cannot_create_supplier(): void
    {
        $response = $this->postJson('/api/v1/suppliers', [
            'name' => 'Anon',
            'phone' => '9876543244',
            'address' => 'Address',
            'supplier_type' => 'farmer',
            'payment_terms' => 'cash',
        ]);

        $response->assertStatus(401);
    }

    #[Test]
    public function business_owner_can_list_suppliers_in_business_mode(): void
    {
        [$owner, $business, $branch] = $this->createBusinessOwner();

        // Two suppliers in this business
        $this->createSupplier($branch);
        $this->createSupplier($branch, ['name' => 'Second Supplier']);

        // Another business's supplier must NOT appear
        $otherBusiness = Business::factory()->create();
        $otherBranch = Branch::factory()->create(['business_id' => $otherBusiness->id]);
        $this->createSupplier($otherBranch, ['name' => 'Other Business Supplier']);

        $this->actingAs($owner);

        $response = $this->withHeaders([
            'X-Business-Context' => $business->id,
        ])->getJson('/api/v1/suppliers');

        $response->assertOk()
            ->assertJsonPath('success', true);

        $names = collect($response->json('data.data'))->pluck('name');
        $this->assertTrue($names->contains('Test Supplier'));
        $this->assertTrue($names->contains('Second Supplier'));
        $this->assertFalse($names->contains('Other Business Supplier'));
    }

    #[Test]
    public function business_owner_can_filter_suppliers_by_type_and_search(): void
    {
        [$owner, $business, $branch] = $this->createBusinessOwner();

        $this->createSupplier($branch, ['supplier_type' => 'farmer', 'name' => 'Milk Farmer']);
        $this->createSupplier($branch, ['supplier_type' => 'branded_company', 'name' => 'Packaging Co']);

        $this->actingAs($owner);

        // Filter by type
        $this->withHeaders(['X-Business-Context' => $business->id])
            ->getJson('/api/v1/suppliers?supplier_type=farmer')
            ->assertOk()
            ->assertJsonCount(1, 'data.data');

        // Search by name
        $this->withHeaders(['X-Business-Context' => $business->id])
            ->getJson('/api/v1/suppliers?search=Packaging')
            ->assertOk()
            ->assertJsonCount(1, 'data.data')
            ->assertJsonPath('data.data.0.name', 'Packaging Co');
    }

    #[Test]
    public function manager_is_locked_to_own_branch(): void
    {
        [$owner, $business, $branch] = $this->createBusinessOwner();

        $branch2 = Branch::factory()->create(['business_id' => $business->id]);
        $this->createSupplier($branch, ['name' => 'Branch One Supplier']);
        $this->createSupplier($branch2, ['name' => 'Branch Two Supplier']);

        $manager = $this->createManagerInBranch($branch);
        $this->actingAs($manager);

        // Manager locked to own branch - branch context headers are ignored
        $response = $this->withHeaders([
            'X-Business-Context' => $business->id,
            'X-Branch-Context' => $branch2->id, // attempt to switch
        ])->getJson('/api/v1/suppliers');

        $response->assertOk();

        $names = collect($response->json('data.data'))->pluck('name');
        $this->assertTrue($names->contains('Branch One Supplier'));
        $this->assertFalse($names->contains('Branch Two Supplier'));
    }

    #[Test]
    public function business_owner_can_view_supplier_details(): void
    {
        [$owner, $business, $branch] = $this->createBusinessOwner();
        $supplier = $this->createSupplier($branch, ['name' => 'Detail Supplier']);

        $this->actingAs($owner);

        $this->withHeaders(['X-Business-Context' => $business->id])
            ->getJson("/api/v1/suppliers/{$supplier->id}")
            ->assertOk()
            ->assertJsonPath('success', true)
            ->assertJsonPath('data.id', $supplier->id)
            ->assertJsonPath('data.name', 'Detail Supplier');
    }

    #[Test]
    public function business_owner_cannot_view_other_business_supplier(): void
    {
        [$owner, $business] = $this->createBusinessOwner();
        $otherBusiness = Business::factory()->create();
        $otherBranch = Branch::factory()->create(['business_id' => $otherBusiness->id]);
        $otherSupplier = $this->createSupplier($otherBranch, ['name' => 'Foreign Supplier']);

        $this->actingAs($owner);

        // Cross-business access is denied: either an explicit policy 403 or a
        // scope-filtered 404 (tenant isolation) — both prove no data leak.
        $response = $this->withHeaders(['X-Business-Context' => $business->id])
            ->getJson("/api/v1/suppliers/{$otherSupplier->id}");

        $this->assertContains($response->status(), [403, 404]);
        $this->assertArrayNotHasKey('data', $response->json() ?? []);
    }

    #[Test]
    public function business_owner_can_update_supplier(): void
    {
        [$owner, $business, $branch] = $this->createBusinessOwner();
        $supplier = $this->createSupplier($branch, ['name' => 'Old Name']);

        $this->actingAs($owner);

        $response = $this->withHeaders([
            'X-Business-Context' => $business->id,
            'X-Branch-Context' => $branch->id,
        ])->putJson("/api/v1/suppliers/{$supplier->id}", [
            'name' => 'Updated Name',
            'phone' => '9876543255',
            'address' => 'Updated Address',
            'supplier_type' => 'farmer',
            'payment_terms' => 'credit',
        ]);

        $response->assertOk()
            ->assertJsonPath('success', true)
            ->assertJsonPath('data.name', 'Updated Name');

        $supplier->refresh();
        $this->assertSame('Updated Name', $supplier->name);
        $this->assertSame('credit', $supplier->payment_terms);
    }

    #[Test]
    public function update_rejects_invalid_supplier_type(): void
    {
        [$owner, $business, $branch] = $this->createBusinessOwner();
        $supplier = $this->createSupplier($branch);

        $this->actingAs($owner);

        $this->withHeaders([
            'X-Business-Context' => $business->id,
            'X-Branch-Context' => $branch->id,
        ])->putJson("/api/v1/suppliers/{$supplier->id}", [
            'name' => 'Bad Type',
            'phone' => '9876543266',
            'address' => 'Address',
            'supplier_type' => 'alien',
            'payment_terms' => 'cash',
        ])->assertStatus(422);
    }

    #[Test]
    public function business_owner_can_delete_supplier_without_transactions(): void
    {
        [$owner, $business, $branch] = $this->createBusinessOwner();
        $supplier = $this->createSupplier($branch);

        $this->actingAs($owner);

        $this->withHeaders([
            'X-Business-Context' => $business->id,
            'X-Branch-Context' => $branch->id,
        ])->deleteJson("/api/v1/suppliers/{$supplier->id}")
            ->assertOk()
            ->assertJsonPath('success', true);

        $this->assertSoftDeleted('suppliers', ['id' => $supplier->id]);
    }

    #[Test]
    public function statistics_counts_suppliers_in_business_mode(): void
    {
        [$owner, $business, $branch] = $this->createBusinessOwner();

        $this->createSupplier($branch, ['supplier_type' => 'farmer', 'is_active' => true]);
        $this->createSupplier($branch, ['supplier_type' => 'farmer', 'is_active' => true]);
        $this->createSupplier($branch, ['supplier_type' => 'branded_company', 'is_active' => false]);

        // Other business data must not leak
        $otherBusiness = Business::factory()->create();
        $otherBranch = Branch::factory()->create(['business_id' => $otherBusiness->id]);
        $this->createSupplier($otherBranch, ['supplier_type' => 'farmer', 'is_active' => true]);

        $this->actingAs($owner);

        $response = $this->withHeaders([
            'X-Business-Context' => $business->id,
        ])->getJson('/api/v1/suppliers/statistics');

        $response->assertOk()
            ->assertJsonPath('success', true)
            ->assertJsonPath('data.total_suppliers', 3)
            ->assertJsonPath('data.active_suppliers', 2)
            ->assertJsonPath('data.inactive_suppliers', 1)
            ->assertJsonPath('data.by_type.farmer', 2)
            ->assertJsonPath('data.by_type.branded_company', 1);
    }

    #[Test]
    public function search_endpoint_finds_supplier_by_name(): void
    {
        // KNOWN CODE BUG: SupplierController::search() uses `$query = $request->query`
        // which is an InputBag object, not a string. Interpolating it into
        // `"%{$query}%"` throws "Object of class ... InputBag could not be
        // converted to string" → the endpoint always returns 500.
        // This test documents the defect and is expected to FAIL until the
        // controller is fixed (per task rules, code must not be changed to
        // make tests pass).
        [$owner, $business, $branch] = $this->createBusinessOwner();
        $this->createSupplier($branch, ['name' => 'Needle Supplier']);

        $this->actingAs($owner);

        $response = $this->withHeaders([
            'X-Business-Context' => $business->id,
            'X-Branch-Context' => $branch->id,
        ])->getJson('/api/v1/suppliers/search?query=Needle');

        $response->assertOk()
            ->assertJsonPath('success', true);

        $names = collect($response->json('data'))->pluck('name');
        $this->assertTrue($names->contains('Needle Supplier'));
    }
}
