<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Models\Branch;
use App\Models\Customer;
use App\Models\ProductVariant;
use App\Models\Subscription;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;
use Tests\TestHelpers;

/**
 * API tests for SubscriptionController endpoints not covered by SubscriptionManagementTest.
 *
 * SubscriptionManagementTest covers:
 * - POST /subscriptions (create)
 * - PUT /subscriptions/{id}/pause (pause)
 * - PUT /subscriptions/{id}/resume (resume)
 * - PUT /subscriptions/{id} (update)
 *
 * This file covers:
 * - GET    /api/v1/subscriptions                (index)
 * - GET    /api/v1/subscriptions/all            (all)
 * - GET    /api/v1/subscriptions/analytics      (analytics)
 * - GET    /api/v1/subscriptions/expired        (expired)
 * - GET    /api/v1/subscriptions/{id}           (show)
 * - GET    /api/v1/subscriptions/{id}/logs      (logs)
 * - DELETE /api/v1/subscriptions/{id}           (destroy — soft-cancel)
 *
 * NOTE: Controller has a `cancel()` method that is NOT routed in routes/api.php
 * (frontend cancels by calling DELETE /subscriptions/{id} which is destroy()).
 * Not registering a `/cancel` route here since the frontend does not use it.
 */
#[Group('subscriptions')]
class SubscriptionControllerTest extends TestCase
{
    use RefreshDatabase, TestHelpers;

    protected Branch $branch;

    protected User $manager;

    protected Customer $customer;

    protected ProductVariant $product;

    protected Subscription $subscription;

    protected function setUp(): void
    {
        parent::setUp();
        $this->artisan('migrate');

        $this->branch = $this->createBranch();
        $this->manager = $this->createUser($this->branch, ['manager']);
        $this->customer = $this->createCustomer($this->branch);
        $this->product = $this->createProduct();
        $this->createPrice($this->product, $this->manager);
        $this->createInventory($this->branch, $this->product, 100.0);

        $this->subscription = $this->createSubscription($this->customer, $this->product);
    }

    /** Authenticate as the manager with branch/business context headers. */
    private function asManager(): void
    {
        $this->actingAsUser($this->manager);
    }

    // ==================== INDEX ====================

    #[Test]
    public function manager_can_list_subscriptions_in_branch(): void
    {
        $this->asManager();
        $response = $this->getJson('/api/v1/subscriptions');

        $response->assertOk()
            ->assertJsonPath('success', true)
            ->assertJsonStructure([
                'data' => ['data', 'current_page', 'per_page', 'total', 'last_page'],
            ])
            ->assertJsonPath('data.total', 1);
    }

    #[Test]
    public function index_filters_by_status(): void
    {
        $this->asManager();
        // Deactivate subscription
        $this->subscription->update(['is_active' => false]);

        $response = $this->getJson('/api/v1/subscriptions?status=active');

        $response->assertOk()
            ->assertJsonPath('data.total', 0);
    }

    #[Test]
    public function index_filters_by_customer_id(): void
    {
        $this->asManager();
        $response = $this->getJson('/api/v1/subscriptions?customer_id='.$this->customer->id);

        $response->assertOk()
            ->assertJsonPath('data.total', 1)
            ->assertJsonPath('data.data.0.customer_id', $this->customer->id);
    }

    // ==================== ALL ====================

    #[Test]
    public function manager_can_get_all_subscriptions(): void
    {
        $this->asManager();
        $response = $this->getJson('/api/v1/subscriptions/all');

        $response->assertOk()
            ->assertJsonPath('success', true)
            ->assertJsonIsArray('data');
    }

    // ==================== ANALYTICS ====================

    #[Test]
    public function manager_can_get_subscription_analytics(): void
    {
        $this->asManager();
        $response = $this->getJson('/api/v1/subscriptions/analytics');

        $response->assertOk()
            ->assertJsonPath('success', true)
            ->assertJsonStructure([
                'data' => [
                    'total_active_subscriptions',
                    'total_paused_subscriptions',
                    'total_cancelled_subscriptions',
                    'total_revenue_projection',
                    'monthly_revenue_projection',
                    'popular_products',
                    'subscription_trends',
                    'customer_breakdown',
                    'delivery_schedule_breakdown',
                ],
            ])
            ->assertJsonPath('data.total_active_subscriptions', 1);
    }

    // ==================== EXPIRED ====================

    #[Test]
    public function manager_can_get_expired_subscriptions(): void
    {
        $this->asManager();
        // Set end_date in the past
        $this->subscription->update(['end_date' => now()->subDays(30)->toDateString()]);

        $response = $this->getJson('/api/v1/subscriptions/expired');

        $response->assertOk()
            ->assertJsonPath('success', true)
            // expired() wraps SubscriptionResource::collection($paginator)->response()->getData(true)
            // → outer data contains resource 'data' + pagination 'links'/'meta'
            ->assertJsonStructure(['data' => ['data']]);
    }

    // ==================== SHOW ====================

    #[Test]
    public function manager_can_view_subscription_details(): void
    {
        $this->asManager();
        $response = $this->getJson('/api/v1/subscriptions/'.$this->subscription->id);

        $response->assertOk()
            ->assertJsonPath('success', true)
            ->assertJsonPath('data.customer_id', $this->customer->id)
            ->assertJsonPath('data.product_variant_id', $this->product->id);
    }

    #[Test]
    public function show_returns_404_for_missing_subscription(): void
    {
        $this->asManager();
        $response = $this->getJson('/api/v1/subscriptions/'.(string) \Illuminate\Support\Str::uuid());

        $response->assertNotFound();
    }

    // ==================== LOGS ====================

    #[Test]
    public function manager_can_view_subscription_logs(): void
    {
        $this->asManager();
        // Create a log entry
        DB::table('subscription_logs')->insert([
            'id' => DB::raw('uuid_generate_v7()'),
            'subscription_id' => $this->subscription->id,
            'action' => 'updated',
            'old_values' => json_encode(['is_active' => false]),
            'new_values' => json_encode(['is_active' => true]),
            'user_id' => $this->manager->id,
            'ip_address' => '127.0.0.1',
            'created_at' => now(),
        ]);

        $response = $this->getJson('/api/v1/subscriptions/'.$this->subscription->id.'/logs');

        $response->assertOk()
            ->assertJsonPath('success', true)
            ->assertJsonIsArray('data');
    }

    // ==================== DESTROY ====================

    #[Test]
    public function manager_can_delete_subscription(): void
    {
        $this->asManager();
        $response = $this->deleteJson('/api/v1/subscriptions/'.$this->subscription->id);

        $response->assertOk()
            ->assertJsonPath('success', true)
            ->assertJsonPath('message', 'Subscription cancelled successfully');

        // destroy() soft-cancels: deactivates subscription + logs cancellation
        $this->assertDatabaseHas('subscriptions', [
            'id' => $this->subscription->id,
            'is_active' => false,
            'end_date' => now()->toDateString(),
        ]);

        $this->assertDatabaseHas('subscription_logs', [
            'subscription_id' => $this->subscription->id,
            'action' => 'cancelled',
        ]);
    }

    // ==================== PERMISSIONS ====================

    #[Test]
    public function delivery_staff_can_access_subscriptions(): void
    {
        // NOTE: index() does NOT check roles — only verifies business/branch ownership.
        // Delivery staff can access subscriptions if they belong to their branch.
        $delivery = $this->createUser($this->branch, ['delivery_staff']);

        $response = $this->actingAs($delivery, 'sanctum')
            ->withHeader('X-Business-Context', $this->branch->business_id)
            ->withHeader('X-Branch-Context', $this->branch->id)
            ->getJson('/api/v1/subscriptions');

        $response->assertOk();
    }

    #[Test]
    public function unauthenticated_cannot_access_subscriptions(): void
    {
        Auth::logout();  // clear auth from TestHelpers::createSubscription

        $response = $this->getJson('/api/v1/subscriptions');

        // Auth middleware must reject
        $this->assertContains($response->status(), [401, 403], 'Unauthenticated should get 401/403, not '.$response->status());
    }
}
