<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Models\Business;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;
use Tests\TestHelpers;

/**
 * Regression tests for subscription tenant-key resolution.
 *
 * SubscriptionController::store() wrote `$request->user()->business_id`, which
 * is null for portal owners (migration 2025_10_16_000007 seeds them that way,
 * and EnforceBusinessBinding does not backfill portal_business_context). The
 * subscriptions.business_id column is NOT NULL, so the request died with:
 *
 *   SQLSTATE[23502]: null value in column "business_id" of relation
 *   "subscriptions" violates not-null constraint
 *
 * The branch is always available in this path, so its business is the
 * authoritative tenant key.
 */
#[Group('tenant-key')]
class SubscriptionBusinessIdTest extends TestCase
{
    use RefreshDatabase, TestHelpers;

    /**
     * Build the minimal portal-owner scenario once for both tests below.
     *
     * @return array{business: Business, branch: \App\Models\Branch, owner: User}
     */
    protected function seedPortalOwnerContext(): array
    {
        $this->artisan('migrate');

        $business = Business::create([
            'business_name' => 'Subscription Business',
            'contact_person' => 'Owner',
            'email' => 'subscription@example.com',
            'phone' => '8888000002',
            'business_code' => 'SUB'.rand(100, 999),
            'business_type' => 'dairy',
            'subscription_plan' => 'premium',
            'subscription_status' => 'active',
            'is_active' => true,
        ]);

        $branch = $this->createBranch(['business_id' => $business->id]);

        // Portal owner: no business and no branch on the user row.
        $owner = $this->createUser($branch, ['owner'], [
            'branch_id' => null,
            'business_id' => null,
            'name' => 'Portal Owner (null business)',
        ]);

        return ['business' => $business, 'branch' => $branch, 'owner' => $owner];
    }

    /** Create a subscription as the portal owner through the real HTTP stack. */
    protected function createSubscriptionAsPortalOwner(array $context): \App\Models\Subscription
    {
        $customer = $this->createCustomer($context['branch']);
        $product = $this->createProduct();
        $this->createPrice($product, $context['owner']);
        $this->createInventory($context['branch'], $product, 100.0);

        $this->actingAs($context['owner'], 'sanctum')
            ->withHeader('X-Business-Context', $context['business']->id)
            ->withHeader('X-Branch-Context', $context['branch']->id);

        $response = $this->postJson('/api/v1/subscriptions', [
            'customer_id' => $customer->id,
            'product_variant_id' => $product->id,
            'subscription_type' => 'daily',
            'delivery_schedule_type' => 'daily',
            'billing_type' => 'prepaid',
            'delivery_slot' => 'morning',
            'quantity' => 1,
            'unit_price' => 100.00,
            'start_date' => now()->toDateString(),
            'end_date' => now()->addMonth()->toDateString(),
        ]);

        $response->assertCreated();

        return \App\Models\Subscription::find($response->json('data.id') ?? $response->json('data.subscription.id'));
    }

    #[Test]
    public function portal_owner_subscription_stores_the_branch_business_id(): void
    {
        $context = $this->seedPortalOwnerContext();
        $subscription = $this->createSubscriptionAsPortalOwner($context);

        $this->assertNotNull($subscription);

        $this->assertDatabaseHas('subscriptions', [
            'id' => $subscription->id,
            'branch_id' => $context['branch']->id,
            'business_id' => $context['business']->id,
        ]);
    }

    #[Test]
    public function portal_owner_subscription_update_preserves_the_business_id(): void
    {
        $context = $this->seedPortalOwnerContext();
        $subscription = $this->createSubscriptionAsPortalOwner($context);

        $this->actingAs($context['owner'], 'sanctum')
            ->withHeader('X-Business-Context', $context['business']->id)
            ->withHeader('X-Branch-Context', $context['branch']->id);

        $response = $this->putJson('/api/v1/subscriptions/' . $subscription->id, [
            'unit_price' => 120.00,
            'delivery_slot' => 'evening',
        ]);

        $response->assertOk();

        $this->assertDatabaseHas('subscriptions', [
            'id' => $subscription->id,
            'business_id' => $context['business']->id,
        ]);
    }
}
