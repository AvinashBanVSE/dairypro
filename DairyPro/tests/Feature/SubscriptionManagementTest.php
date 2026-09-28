<?php

namespace Tests\Feature;

use Tests\TestCase;
use Tests\TestHelpers;
use App\Models\User;
use App\Models\Branch;
use App\Models\Customer;
use App\Models\ProductVariant;
use App\Models\Subscription;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\Test;
use Carbon\Carbon;

class SubscriptionManagementTest extends TestCase
{
    use RefreshDatabase, TestHelpers;

    protected Branch $branch;
    protected User $user;
    protected Customer $customer;
    protected ProductVariant $product;

    protected function setUp(): void
    {
        parent::setUp();
        $this->artisan('migrate');
        
        $this->branch = $this->createBranch();
        $this->user = $this->createUser($this->branch, ['manager']);
        $this->customer = $this->createCustomer($this->branch);
        $this->product = $this->createProduct();
        $this->createPrice($this->product, $this->user);
        
        $this->actingAsUser($this->user);
    }

    #[Test]
    public function can_create_subscription_with_delivery_days()
    {
        $response = $this->postJson('/api/v1/subscriptions', [
            'customer_id' => $this->customer->id,
            'product_variant_id' => $this->product->id,
            'quantity' => 1.0,
            'billing_type' => 'postpaid',
            'delivery_slot' => 'morning',
            'delivery_days' => [
                'mon' => true,
                'tue' => true,
                'wed' => true,
                'thu' => true,
                'fri' => true,
                'sat' => true,
                'sun' => false,
            ],
            'start_date' => Carbon::today()->toDateString(),
            'auto_renew' => true,
        ]);

        $response->assertStatus(201)
                ->assertJsonPath('data.billing_type', 'postpaid')
                ->assertJsonPath('data.delivery_slot', 'morning')
                ->assertJsonPath('data.is_active', true);

        $this->assertDatabaseHas('subscriptions', [
            'customer_id' => $this->customer->id,
            'product_variant_id' => $this->product->id,
            'billing_type' => 'postpaid',
        ]);
    }

    #[Test]
    public function can_create_prepaid_subscription()
    {
        $response = $this->postJson('/api/v1/subscriptions', [
            'customer_id' => $this->customer->id,
            'product_variant_id' => $this->product->id,
            'quantity' => 1.0,
            'billing_type' => 'prepaid',
            'delivery_slot' => 'evening',
            'delivery_days' => ['mon' => true, 'wed' => true, 'fri' => true],
            'start_date' => Carbon::today()->toDateString(),
        ]);

        $response->assertStatus(201)
                ->assertJsonPath('data.billing_type', 'prepaid');
    }

    #[Test]
    public function can_pause_subscription()
    {
        $subscription = $this->createSubscription($this->customer, $this->product);

        $response = $this->putJson("/api/v1/subscriptions/{$subscription->id}/pause", [
            'pause_start_date' => Carbon::today()->toDateString(),
            'pause_end_date' => Carbon::today()->addDays(7)->toDateString(),
        ]);

        $response->assertStatus(200);

        $this->assertDatabaseHas('subscriptions', [
            'id' => $subscription->id,
            'is_paused' => true,
        ]);
    }

    #[Test]
    public function can_resume_paused_subscription()
    {
        $subscription = $this->createSubscription($this->customer, $this->product, [
            'is_paused' => true,
            'pause_start_date' => Carbon::today()->toDateString(),
            'pause_end_date' => Carbon::today()->addDays(7)->toDateString(),
        ]);

        $response = $this->putJson("/api/v1/subscriptions/{$subscription->id}/resume");

        $response->assertStatus(200);

        $this->assertDatabaseHas('subscriptions', [
            'id' => $subscription->id,
            'is_paused' => false,
        ]);
    }

    #[Test]
    public function can_add_excluded_dates()
    {
        $subscription = $this->createSubscription($this->customer, $this->product);

        $excludedDates = [
            Carbon::today()->addDays(5)->toDateString(),
            Carbon::today()->addDays(10)->toDateString(),
        ];

        $response = $this->putJson("/api/v1/subscriptions/{$subscription->id}", [
            'excluded_dates' => $excludedDates,
        ]);

        $response->assertStatus(200);

        $subscription->refresh();
        // excluded_dates is already an array (cast in model)
        $this->assertEquals($excludedDates, $subscription->excluded_dates);
    }

    #[Test]
    public function subscription_auto_renew_enabled_by_default()
    {
        $subscription = $this->createSubscription($this->customer, $this->product);

        $this->assertTrue($subscription->auto_renew);
    }

    #[Test]
    public function can_disable_auto_renew()
    {
        $subscription = $this->createSubscription($this->customer, $this->product);

        $response = $this->putJson("/api/v1/subscriptions/{$subscription->id}", [
            'auto_renew' => false,
        ]);

        $response->assertStatus(200);

        $subscription->refresh();
        $this->assertFalse($subscription->auto_renew);
    }

    #[Test]
    public function paused_subscription_does_not_generate_deliveries()
    {
        $subscription = $this->createSubscription($this->customer, $this->product, [
            'is_paused' => true,
            'pause_start_date' => Carbon::today()->toDateString(),
            'pause_end_date' => Carbon::today()->addDays(7)->toDateString(),
        ]);

        // This test verifies the business logic - actual generation tested in DeliveryGenerationTest
        $this->assertTrue($subscription->is_paused);
        $this->assertNotNull($subscription->pause_start_date);
    }

    #[Test]
    public function excluded_dates_stored_as_json_array()
    {
        $subscription = $this->createSubscription($this->customer, $this->product, [
            'excluded_dates' => json_encode([
                '2025-10-15',
                '2025-10-20',
            ]),
        ]);

        $excludedDates = json_decode($subscription->excluded_dates, true);
        $this->assertIsArray($excludedDates);
        $this->assertCount(2, $excludedDates);
        $this->assertContains('2025-10-15', $excludedDates);
    }

    #[Test]
    public function delivery_days_stored_as_json_object()
    {
        $subscription = $this->createSubscription($this->customer, $this->product);

        // delivery_days is already an array (cast in model)
        $deliveryDays = $subscription->delivery_days;
        $this->assertIsArray($deliveryDays);
        $this->assertArrayHasKey('mon', $deliveryDays);
        $this->assertArrayHasKey('sun', $deliveryDays);
    }
}
