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
 * F-02 — Malformed tenant-context header regression tests.
 *
 * HandlePortalOwnerContext ingests the context headers verbatim and several
 * consumers pass the raw value straight into an Eloquent lookup. A non-UUID
 * value makes PostgreSQL raise SQLSTATE 22P02, which surfaces as an HTTP 500
 * whose message contains the SQL text and bindings when APP_DEBUG is enabled.
 * ValidateContextHeaders now rejects that input with a 400 before any query
 * runs.
 *
 * Valid-but-unauthorized identifiers are intentionally NOT rejected here: that
 * stays a 403 owned by EnforceBusinessBinding.
 */
class ContextHeaderValidationTest extends TestCase
{
    use RefreshDatabase, TestHelpers;

    protected Business $business;

    protected Branch $branch;

    protected User $businessOwner;

    protected function setUp(): void
    {
        parent::setUp();
        $this->artisan('migrate');

        $this->business = Business::create([
            'business_name' => 'F02 '.rand(1000, 9999),
            'contact_person' => 'Owner',
            'email' => 'f02-'.rand(100000, 999999).'@test.com',
            'phone' => '8877'.rand(1000, 9999),
            'business_code' => 'F02'.rand(1000, 9999),
            'business_type' => 'dairy',
            'subscription_plan' => 'premium',
            'subscription_status' => 'active',
            'is_active' => true,
        ]);
        $this->branch = $this->createBranch(['business_id' => $this->business->id]);
        $this->businessOwner = $this->createUser($this->branch, ['business_owner']);
    }

    #[Test]
    public function malformed_x_branch_context_is_rejected()
    {
        $response = $this->actingAs($this->businessOwner)
            ->withHeader('X-Branch-Context', 'not-a-uuid')
            ->getJson('/api/v1/invoices');

        $response
            ->assertStatus(400)
            ->assertJsonPath('error_code', 'MALFORMED_CONTEXT')
            ->assertJsonMissingPath('message.SQLSTATE');
    }

    #[Test]
    public function malformed_x_business_context_is_rejected()
    {
        $response = $this->actingAs($this->businessOwner)
            ->withHeader('X-Business-Context', "'; DROP TABLE invoices;--")
            ->getJson('/api/v1/invoices');

        $response
            ->assertStatus(400)
            ->assertJsonPath('error_code', 'MALFORMED_CONTEXT')
            ->assertJsonMissingPath('message.SQLSTATE');
    }

    #[Test]
    public function well_formed_context_header_passes_the_middleware()
    {
        // The header is well formed, so it passes this middleware and proceeds
        // into the route middleware, where EnforceBusinessBinding rejects it:
        // a business owner may not supply a business context at all. That 403
        // proves the request got past the format check.
        $response = $this->actingAs($this->businessOwner)
            ->withHeader('X-Branch-Context', $this->branch->id)
            ->getJson('/api/v1/invoices');

        $response
            ->assertStatus(403)
            ->assertJsonMissingPath('error_code.MALFORMED_CONTEXT');
    }

    #[Test]
    public function absent_context_headers_are_a_no_op()
    {
        // No headers at all: this middleware must not fire. The request instead
        // reaches the controller, which returns its own validation error because
        // the owner has selected neither business nor branch.
        $response = $this->actingAs($this->businessOwner)
            ->withoutHeader('X-Branch-Context')
            ->getJson('/api/v1/invoices');

        $response
            ->assertStatus(400)
            ->assertJsonMissingPath('error_code.MALFORMED_CONTEXT');
    }

    #[Test]
    public function malformed_branch_header_on_a_write_endpoint_is_rejected()
    {
        // A portal owner is the actor F-02 actually protects: enforce.business
        // lets portal owners through unconditionally, so HandlePortalOwnerContext
        // would ingest the raw header value and pass it to a database lookup.
        // ValidateContextHeaders (registered ahead of it in the api prepend)
        // rejects the value first. Either a 400 from this middleware or a 403
        // from a route-level gate is acceptable; a 500 leaking SQL is not.
        $portalOwner = $this->createUser($this->branch, ['owner'], [
            'branch_id' => null,
            'business_id' => null,
            'name' => 'Portal Owner (no tenant)',
        ]);

        $response = $this->actingAs($portalOwner)
            ->withHeader('X-Branch-Context', 'not-a-uuid')
            ->postJson('/api/v1/inventory/add-stock', [
                'product_variant_id' => \Illuminate\Support\Str::uuid()->toString(),
                'quantity' => 10,
                'movement_type' => 'purchase',
                'reason' => 'Malformed header on a write',
            ]);

        $this->assertContains(
            $response->status(),
            [400, 403],
            'Malformed header must be rejected with 400/403, never leak a SQL 500.'
        );
        $response->assertJsonMissingPath('message.SQLSTATE');

        $this->assertDatabaseCount('inventory', 0);
    }
}
