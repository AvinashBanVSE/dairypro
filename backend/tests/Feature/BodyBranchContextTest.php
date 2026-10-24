<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Models\Branch;
use App\Models\Business;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;
use Tests\TestHelpers;

/**
 * D4 — Body branch_id cross-tenant authorisation regression tests.
 *
 * EnforceBusinessBinding validates the X-Branch-Context header only. Seven
 * controllers additionally fall back to $request->input('branch_id') from the
 * request body, and that value was previously returned verbatim. A business
 * owner could therefore write into another business's branch by omitting the
 * header and sending a foreign branch_id in the body.
 *
 * EnforceBodyBranchContext now guards the branch-scoped WRITE endpoints.
 * These tests pin that behaviour: a foreign branch_id is 403, a malformed
 * branch_id is 400, and a branch_id the actor may already reach is still
 * accepted.
 *
 * The header path is covered by AuditPhase1FixesTest and
 * CrossTenantContextMatrixTest; a request carrying X-Branch-Context skips this
 * middleware entirely, so the two mechanisms cannot drift apart.
 */
class BodyBranchContextTest extends TestCase
{
    use RefreshDatabase, TestHelpers;

    protected Business $businessA;

    protected Business $businessB;

    protected Branch $branchA;

    protected Branch $branchB;

    protected User $businessOwnerA;

    private array $productA;

    protected function setUp(): void
    {
        parent::setUp();
        $this->artisan('migrate');

        $this->businessA = Business::create($this->businessAttributes());
        $this->businessB = Business::create($this->businessAttributes());
        $this->branchA = $this->createBranch(['business_id' => $this->businessA->id]);
        $this->branchB = $this->createBranch(['business_id' => $this->businessB->id]);

        $this->businessOwnerA = $this->createUser($this->branchA, ['business_owner']);

        $productA = $this->createProduct([
            'branch_id' => $this->branchA->id,
            'business_id' => $this->businessA->id,
        ]);
        $this->productA = ['id' => $productA->id];
    }

    private function businessAttributes(): array
    {
        return [
            'business_name' => 'D4 '.rand(1000, 9999),
            'contact_person' => 'Owner',
            'email' => 'd4-'.rand(100000, 999999).'@test.com',
            'phone' => '8877'.rand(1000, 9999),
            'business_code' => 'D4'.rand(1000, 9999),
            'business_type' => 'dairy',
            'subscription_plan' => 'premium',
            'subscription_status' => 'active',
            'is_active' => true,
        ];
    }

    /**
     * add-stock payload targeting a branch the actor cannot reach. The write
     * is rejected before any controller code runs, so no data is created.
     */
    private function crossTenantAddStock(string $foreignBranchId): \Illuminate\Testing\TestResponse
    {
        return $this->actingAs($this->businessOwnerA)
            ->withoutHeader('X-Branch-Context')
            ->postJson('/api/v1/inventory/add-stock', [
                'branch_id' => $foreignBranchId,
                'product_variant_id' => $this->productA['id'],
                'quantity' => 10,
                'movement_type' => 'purchase',
                'reason' => 'Cross-tenant write attempt',
            ]);
    }

    #[Test]
    public function business_owner_cannot_write_to_a_foreign_branch_via_body_branch_id()
    {
        $response = $this->crossTenantAddStock($this->branchB->id);

        $response->assertStatus(403)->assertJsonPath('error_code', 'FORBIDDEN');

        // No inventory or movement was created in either tenant.
        $this->assertDatabaseCount('inventory', 0);
        $this->assertDatabaseCount('stock_movements', 0);
    }

    #[Test]
    public function malformed_body_branch_id_is_rejected_without_a_database_lookup()
    {
        $response = $this->crossTenantAddStock('not-a-uuid');

        $response
            ->assertStatus(400)
            ->assertJsonPath('error_code', 'BAD_REQUEST')
            ->assertJsonMissingPath('message.SQLSTATE');

        // A 500 here would mean the value reached PostgreSQL (SQLSTATE 22P02),
        // which would leak the SQL text and bindings when APP_DEBUG is on.
        $this->assertDatabaseCount('inventory', 0);
    }

    #[Test]
    public function nonexistent_body_branch_id_is_not_found()
    {
        $response = $this->crossTenantAddStock(\Illuminate\Support\Str::uuid()->toString());

        $response->assertStatus(404)->assertJsonPath('error_code', 'NOT_FOUND');

        $this->assertDatabaseCount('inventory', 0);
    }

    #[Test]
    public function actor_can_still_write_to_a_branch_of_their_own_business()
    {
        $response = $this->actingAs($this->businessOwnerA)
            ->withoutHeader('X-Branch-Context')
            ->postJson('/api/v1/inventory/add-stock', [
                'branch_id' => $this->branchA->id,
                'product_variant_id' => $this->productA['id'],
                'quantity' => 10,
                'movement_type' => 'purchase',
                'reason' => 'Own-branch write',
            ]);

        $response->assertStatus(200);

        $this->assertDatabaseHas('inventory', [
            'branch_id' => $this->branchA->id,
            'product_variant_id' => $this->productA['id'],
        ]);
    }

    #[Test]
    public function header_carrying_request_bypasses_body_validation()
    {
        // With the header set, EnforceBusinessBinding validates it and records
        // portal_branch_context, so this middleware returns early. The body
        // value is ignored and no branch lookup occurs.
        $response = $this->actingAs($this->businessOwnerA)
            ->withHeader('X-Branch-Context', $this->branchA->id)
            ->postJson('/api/v1/inventory/add-stock', [
                'branch_id' => 'not-a-uuid',
                'product_variant_id' => $this->productA['id'],
                'quantity' => 10,
                'movement_type' => 'purchase',
                'reason' => 'Header takes precedence',
            ]);

        // Not a 400/403 from body validation: the header path wins.
        $response->assertStatus(200)->assertJsonMissingPath('error_code');
    }

    #[Test]
    public function branch_scoped_reads_keep_the_legacy_body_fallback()
    {
        $response = $this->actingAs($this->businessOwnerA)
            ->withoutHeader('X-Branch-Context')
            ->getJson('/api/v1/inventory?branch_id='.$this->branchA->id);

        // Reads are intentionally not guarded: the fallback serves headerless
        // portal/business-mode requests that existing callers depend on.
        $response->assertStatus(200)->assertJsonMissingPath('error_code');
    }
}
