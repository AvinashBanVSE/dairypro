<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Models\Business;
use App\Models\Branch;
use App\Models\Inventory;
use App\Models\StockMovement;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;
use Tests\TestHelpers;

/**
 * D4 — Cross-tenant context investigation matrix.
 *
 * INVESTIGATION ONLY. No production code is changed by this file.
 *
 * Eight controllers (Inventory, POS, Payment, GoodsReceipt, PurchaseOrder,
 * Route, Invoice, Delivery) carry their own private getBranchId() copies.
 * Unlike the shared App\Traits\ValidateBranchContext::getBranchId() used by
 * ProductController, those copies read a fallback `$request->input('branch_id')`
 * from the request body.
 *
 * EnforceBusinessBinding validates the *header* branch context only — for
 * non-portal users it locks `portal_business_context` to the user's own
 * business and checks that a header branch belongs to it. It never inspects
 * the request body.
 *
 * Each method records observed behaviour. A method asserting success against a
 * foreign branch documents a reproducible exposure; one asserting rejection
 * documents a fail-closed cell.
 */
class CrossTenantContextMatrixTest extends TestCase
{
    use RefreshDatabase, TestHelpers;

    protected Business $businessA;

    protected Branch $branchA;

    protected Branch $branchB;

    protected User $managerA;

    protected User $businessOwnerA;

    protected User $portalOwner;

    private array $productA;

    private array $productB;

    protected function setUp(): void
    {
        parent::setUp();
        $this->artisan('migrate');

        $this->businessA = Business::create($this->businessAttributes());
        $this->branchA = $this->createBranch(['business_id' => $this->businessA->id]);
        $this->branchB = $this->createBranch(['business_id' => $this->businessA->id]);

        $this->managerA = $this->createUser($this->branchA, ['manager']);
        $this->businessOwnerA = $this->createUser($this->branchA, ['business_owner']);
        $this->portalOwner = $this->createUser($this->branchA, ['owner'], [
            'branch_id' => null,
            'business_id' => null,
            'name' => 'Portal Owner (no tenant)',
        ]);

        $productA = $this->createProduct(['branch_id' => $this->branchA->id, 'business_id' => $this->businessA->id]);
        $productB = $this->createProduct(['branch_id' => $this->branchB->id, 'business_id' => $this->businessA->id]);

        $this->productA = ['id' => $productA->id];
        $this->productB = ['id' => $productB->id];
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

    private function stockPayload(array $product, ?string $branchId = null): array
    {
        $payload = [
            'product_variant_id' => $product['id'],
            'quantity' => 3,
            'movement_type' => 'purchase',
            'reason' => 'D4 matrix probe',
        ];

        if ($branchId !== null) {
            $payload['branch_id'] = $branchId;
        }

        return $payload;
    }

    /** Add stock as the given user with the given context; asserts nothing. */
    private function addStockAs(User $user, array $payload, array $headers = []): \Illuminate\Testing\TestResponse
    {
        $response = $this->actingAs($user, 'sanctum');

        foreach ($headers as $name => $value) {
            $response->withHeader($name, $value);
        }

        return $response->postJson('/api/v1/inventory/add-stock', $payload);
    }

    private function ownContext(): array
    {
        return [
            'X-Business-Context' => $this->businessA->id,
            'X-Branch-Context' => $this->branchA->id,
        ];
    }

    // --- Scenario A: valid context ---

    #[Test]
    public function manager_with_valid_header_context_writes_stock_in_their_branch(): void
    {
        $this->addStockAs($this->managerA, $this->stockPayload($this->productA), $this->ownContext())->assertOk();

        $this->assertDatabaseHas('inventory', [
            'branch_id' => $this->branchA->id,
            'product_variant_id' => $this->productA['id'],
            'business_id' => $this->businessA->id,
        ]);
    }

    // --- Scenario B: branch context names another branch ---

    #[Test]
    public function manager_is_locked_to_their_assigned_branch_regardless_of_the_header(): void
    {
        // A manager is not one of the roles the local resolver special-cases, so
        // the header is ignored and the write lands in the user's own branch.
        $this->addStockAs($this->managerA, $this->stockPayload($this->productA), [
            'X-Business-Context' => $this->businessA->id,
            'X-Branch-Context' => $this->branchB->id,
        ])->assertOk();

        $this->assertDatabaseHas('inventory', [
            'branch_id' => $this->branchA->id,
            'product_variant_id' => $this->productA['id'],
        ]);
        $this->assertDatabaseMissing('inventory', [
            'branch_id' => $this->branchB->id,
            'product_variant_id' => $this->productA['id'],
        ]);
    }

    #[Test]
    public function business_owner_can_write_into_a_sibling_branch_of_their_business(): void
    {
        $this->addStockAs($this->businessOwnerA, $this->stockPayload($this->productB), [
            'X-Business-Context' => $this->businessA->id,
            'X-Branch-Context' => $this->branchB->id,
        ])->assertOk();

        // Within a single business this is not tenant leakage.
        $this->assertDatabaseHas('inventory', [
            'branch_id' => $this->branchB->id,
            'product_variant_id' => $this->productB['id'],
            'business_id' => $this->businessA->id,
        ]);
    }

    #[Test]
    public function business_owner_header_pointing_at_another_business_is_rejected(): void
    {
        $foreignBusiness = Business::create($this->businessAttributes());
        $foreignBranch = $this->createBranch(['business_id' => $foreignBusiness->id]);

        $this->addStockAs($this->businessOwnerA, $this->stockPayload($this->productA), [
            'X-Business-Context' => $foreignBusiness->id,
            'X-Branch-Context' => $foreignBranch->id,
        ])->assertStatus(403);

        $this->assertEquals(0, Inventory::count());
        $this->assertEquals(0, StockMovement::count());
    }

    // --- Scenario C: header and body parameter conflict ---

    #[Test]
    public function header_branch_context_wins_over_a_conflicting_body_branch_id(): void
    {
        $this->addStockAs($this->businessOwnerA, $this->stockPayload($this->productA, branchId: $this->branchB->id), [
            'X-Business-Context' => $this->businessA->id,
            'X-Branch-Context' => $this->branchA->id,
        ])->assertOk();

        // The validated header wins; nothing lands in the body's branch.
        $this->assertDatabaseHas('inventory', [
            'branch_id' => $this->branchA->id,
            'product_variant_id' => $this->productA['id'],
        ]);
        $this->assertDatabaseMissing('inventory', [
            'branch_id' => $this->branchB->id,
            'product_variant_id' => $this->productA['id'],
        ]);
    }

    // --- Scenario D: body parameter only, no context headers ---

    #[Test]
    public function documented_exposure_business_owner_body_branch_id_bypasses_the_business_check(): void
    {
        // FINDING (D4): with no X-Branch-Context header there is nothing for
        // EnforceBusinessBinding to validate, so the local getBranchId()
        // returns $request->input('branch_id') from the body unchecked. The
        // body value is never cross-checked against the caller's business.
        $foreignBusiness = Business::create($this->businessAttributes());
        $foreignBranch = $this->createBranch(['business_id' => $foreignBusiness->id]);

        $this->addStockAs($this->businessOwnerA, $this->stockPayload($this->productA, branchId: $foreignBranch->id), [
            'X-Business-Context' => $this->businessA->id,
        ])->assertOk();

        // The write succeeds and Inventory's creating hook stamps the FOREIGN
        // business id. Tenant-key integrity holds (business_id and branch_id
        // agree) but a business_owner of A drove a stock write into B's branch.
        $this->assertDatabaseHas('inventory', [
            'branch_id' => $foreignBranch->id,
            'product_variant_id' => $this->productA['id'],
            'business_id' => $foreignBusiness->id,
        ]);
        $this->assertDatabaseHas('stock_movements', [
            'branch_id' => $foreignBranch->id,
            'created_by' => $this->businessOwnerA->id,
        ]);
    }

    #[Test]
    public function manager_is_not_redirected_by_a_body_branch_id_without_headers(): void
    {
        // Without any headers a business owner gets a hard 400, so the body
        // parameter cannot be their fallback either.
        $this->addStockAs($this->businessOwnerA, $this->stockPayload($this->productA))->assertStatus(400);

        // Managers never read the body branch_id: their branch is fixed.
        $foreignBusiness = Business::create($this->businessAttributes());
        $foreignBranch = $this->createBranch(['business_id' => $foreignBusiness->id]);

        $this->addStockAs($this->managerA, $this->stockPayload($this->productA, branchId: $foreignBranch->id))->assertOk();

        $this->assertDatabaseHas('inventory', [
            'branch_id' => $this->branchA->id,
            'product_variant_id' => $this->productA['id'],
            'business_id' => $this->businessA->id,
        ]);
        $this->assertDatabaseMissing('inventory', [
            'branch_id' => $foreignBranch->id,
        ]);
    }

    // --- Scenario E: invalid branch identifiers ---

    #[Test]
    public function a_nonexistent_branch_uuid_in_the_header_is_rejected_without_writes(): void
    {
        $this->addStockAs($this->businessOwnerA, $this->stockPayload($this->productA), [
            'X-Business-Context' => $this->businessA->id,
            'X-Branch-Context' => '00000000-0000-4000-8000-000000000000',
        ])->assertStatus(403);

        $this->assertEquals(0, Inventory::count());
        $this->assertEquals(0, StockMovement::count());
    }

    #[Test]
    public function documented_gap_a_malformed_branch_uuid_surfaces_a_500_with_sql_details(): void
    {
        // FINDING (D4): EnforceBusinessBinding passes the raw header value
        // straight to Branch::find(). A non-UUID string reaches PostgreSQL as a
        // uuid parameter and aborts with 22P02, which the handler renders as a
        // 500 whose body contains the raw SQL. Two problems:
        //   1. a client-supplied typo yields a 5xx instead of a 4xx, and
        //   2. the response body discloses SQLSTATE plus the query text.
        // No rows are written.
        $response = $this->addStockAs($this->businessOwnerA, $this->stockPayload($this->productA), [
            'X-Business-Context' => $this->businessA->id,
            'X-Branch-Context' => 'not-a-uuid',
        ]);

        $response->assertStatus(500);
        $this->assertStringContainsString('SQLSTATE', $response->getContent());
        // The failing statement is the middleware's own `branches` lookup, so
        // the request never reached addStock and no rows were written.
        $this->assertStringContainsString('branches', $response->getContent());

        // Third consequence: the aborted transaction poisons the connection, so
        // any later query on it fails with 25P02.
        $poisoned = false;
        try {
            DB::table('inventory')->count();
        } catch (\Illuminate\Database\QueryException $e) {
            $poisoned = str_contains($e->getMessage(), '25P02');
        }
        $this->assertTrue($poisoned, 'expected the aborted transaction to poison the connection');
    }

    // --- Portal owner variants ---

    #[Test]
    public function portal_owner_with_context_headers_writes_into_the_selected_branch(): void
    {
        $this->addStockAs($this->portalOwner, $this->stockPayload($this->productB), [
            'X-Business-Context' => $this->businessA->id,
            'X-Branch-Context' => $this->branchB->id,
        ])->assertOk();

        $this->assertDatabaseHas('inventory', [
            'branch_id' => $this->branchB->id,
            'product_variant_id' => $this->productB['id'],
            'business_id' => $this->businessA->id,
        ]);
    }

    #[Test]
    public function documented_gap_portal_owner_mismatched_business_and_branch_headers_are_not_cross_checked(): void
    {
        // FINDING (D4): EnforceBusinessBinding returns early for portal owners
        // without checking that the header branch belongs to the header
        // business, and HandlePortalOwnerContext stores both headers verbatim.
        $foreignBusiness = Business::create($this->businessAttributes());
        $foreignBranch = $this->createBranch(['business_id' => $foreignBusiness->id]);

        $this->addStockAs($this->portalOwner, $this->stockPayload($this->productB), [
            'X-Business-Context' => $this->businessA->id,
            'X-Branch-Context' => $foreignBranch->id,
        ])->assertOk();

        $this->assertDatabaseHas('inventory', [
            'branch_id' => $foreignBranch->id,
            'business_id' => $foreignBusiness->id,
        ]);
    }

    #[Test]
    public function portal_owner_inventory_list_is_scoped_to_the_selected_branch(): void
    {
        $this->addStockAs($this->portalOwner, $this->stockPayload($this->productA), [
            'X-Business-Context' => $this->businessA->id,
            'X-Branch-Context' => $this->branchA->id,
        ])->assertOk();

        $this->actingAs($this->portalOwner, 'sanctum')
            ->withHeader('X-Business-Context', $this->businessA->id)
            ->withHeader('X-Branch-Context', $this->branchB->id)
            ->getJson('/api/v1/inventory')
            ->assertOk();

        // Only branch A carries stock, yet the list was queried for branch B.
        // DB::table() is used because Inventory carries a global
        // PortalOwnerContextScope that would re-scope the model count to the
        // caller's current request context.
        $this->assertEquals(1, DB::table('inventory')->count());
    }
}
