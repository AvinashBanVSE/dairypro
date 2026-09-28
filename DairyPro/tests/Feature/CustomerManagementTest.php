<?php

namespace Tests\Feature;

use Tests\TestCase;
use Tests\TestHelpers;
use App\Models\User;
use App\Models\Branch;
use App\Models\UserRole;
use App\Models\Customer;
use App\Models\Subscription;
use App\Models\ProductVariant;
use App\Models\Brand;
use App\Models\Category;
use App\Models\Subcategory;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\Test;

class CustomerManagementTest extends TestCase
{
    use RefreshDatabase, TestHelpers;

    protected $branch;
    protected $user;
    protected $token;

    protected function setUp(): void
    {
        parent::setUp();
        $this->artisan('migrate');

        $this->branch = $this->createBranch();
        $this->user = $this->createUser($this->branch, ['owner']);
        $this->token = $this->user->createToken('test-token')->plainTextToken;
    }

    #[Test]
    public function customer_soft_delete_preserves_data()
    {
        // Clarification #11: Soft delete only

        $customer = $this->createCustomer($this->branch, [
            'customer_code' => 'CUST001',
            'name' => 'Test Customer',
            'phone' => '9876543220',
            'address' => '123 Main Street',
            'customer_type' => 'retail',
            'is_active' => true,
        ]);

        $response = $this->withHeaders([
            'Authorization' => 'Bearer ' . $this->token,
            'X-Branch-Context' => $this->branch->id,
        ])->deleteJson("/api/v1/customers/{$customer->id}");

        $response->assertStatus(200);

        $customer->refresh();

        // Customer should be soft deleted
        $this->assertFalse($customer->is_active);
        $this->assertNotNull($customer->deleted_at);

        // But data should be preserved
        $this->assertEquals('CUST001', $customer->customer_code);
        $this->assertEquals('Test Customer', $customer->name);
        $this->assertEquals('9876543220', $customer->phone);
    }

    #[Test]
    public function soft_deleted_customer_disappears_from_listing()
    {
        $activeCustomer = $this->createCustomer($this->branch, [
            'customer_code' => 'CUST001',
            'name' => 'Active Customer',
            'phone' => '9876543220',
            'address' => '123 Main Street',
            'customer_type' => 'retail',
            'is_active' => true,
        ]);

        $deletedCustomer = $this->createCustomer($this->branch, [
            'customer_code' => 'CUST002',
            'name' => 'Deleted Customer',
            'phone' => '9876543221',
            'address' => '124 Main Street',
            'customer_type' => 'retail',
            'is_active' => false,
        ]);
        $deletedCustomer->delete();

        $response = $this->withHeaders([
            'Authorization' => 'Bearer ' . $this->token,
            'X-Branch-Context' => $this->branch->id,
        ])->getJson('/api/v1/customers');

        $response->assertStatus(200);

        $customerIds = collect($response->json('data.data'))->pluck('id')->toArray();

        $this->assertContains($activeCustomer->id, $customerIds);
        $this->assertNotContains($deletedCustomer->id, $customerIds);
    }

    #[Test]
    public function check_phone_returns_customer_if_exists()
    {
        // Clarification #3: POS customer check

        $customer = $this->createCustomer($this->branch, [
            'customer_code' => 'CUST001',
            'name' => 'Ram Kumar',
            'phone' => '9876543220',
            'address' => '123 Main Street',
            'customer_type' => 'retail',
            'is_active' => true,
        ]);

        $response = $this->withHeaders([
            'Authorization' => 'Bearer ' . $this->token,
            'X-Branch-Context' => $this->branch->id,
        ])->postJson('/api/v1/customers/check-phone', [
            'phone' => '9876543220',
        ]);

        $response->assertStatus(200)
                ->assertJson([
                    'success' => true,
                    'data' => [
                        'exists' => true,
                        'customer_id' => $customer->id,
                        'customer_name' => 'Ram Kumar',
                    ],
                ]);

        $this->assertStringContainsString('Link this sale', $response->json('data.warning'));
    }

    #[Test]
    public function check_phone_returns_not_found_if_customer_does_not_exist()
    {
        $response = $this->withHeaders([
            'Authorization' => 'Bearer ' . $this->token,
            'X-Business-Context' => $this->branch->business_id,
            'X-Branch-Context' => $this->branch->id,
        ])->postJson('/api/v1/customers/check-phone', [
            'phone' => '9999999999',
        ]);

        $response->assertStatus(200)
                ->assertJson([
                    'success' => true,
                    'data' => [
                        'exists' => false,
                    ],
                ]);
    }

    #[Test]
    public function customer_creation_requires_plain_text_address()
    {
        $this->actingAsUser($this->user);

        $response = $this->withHeaders([
            'Authorization' => 'Bearer ' . $this->token,
            'X-Business-Context' => $this->branch->business_id,
            'X-Branch-Context' => $this->branch->id,
        ])->postJson('/api/v1/customers', [
            'name' => 'New Customer',
            'phone' => '9876543230',
            'address' => '456 Main Road, Sector 12, Delhi', // Plain text
            'customer_type' => 'retail',
        ]);

        $response->assertStatus(201);

        $customer = Customer::where('phone', '9876543230')->first();
        $this->assertNotNull($customer);
        $this->assertEquals('456 Main Road, Sector 12, Delhi', $customer->address);
        // Verify address is plain text (no coordinate columns in customers table)
        $this->assertIsString($customer->address);
    }

    #[Test]
    public function cannot_delete_customer_with_active_subscriptions()
    {
        $customer = $this->createCustomer($this->branch, [
            'customer_code' => 'CUST001',
            'name' => 'Test Customer',
            'phone' => '9876543230',
            'address' => '123 Main Street',
            'customer_type' => 'retail',
            'is_active' => true,
        ]);

        $product = $this->createProduct();

        Subscription::create([
            'branch_id' => $this->branch->id,
            'business_id' => $this->branch->business_id,
            'customer_id' => $customer->id,
            'product_variant_id' => $product->id,
            'package_quantity' => 1,
            'billing_type' => 'postpaid',
            'delivery_slot' => 'morning',
            'delivery_days' => ['mon' => true, 'tue' => true, 'wed' => true, 'thu' => true, 'fri' => true, 'sat' => true, 'sun' => false],
            'start_date' => '2025-06-01',
            'is_active' => true,
        ]);

        $this->actingAsUser($this->user);

        $response = $this->deleteJson("/api/v1/customers/{$customer->id}");

        $response->assertStatus(400)
                ->assertJsonPath('success', false);

        $this->assertStringContainsString('Cannot delete customer', $response->json('message'));
    }

    #[Test]
    public function customer_code_is_auto_generated_if_not_provided()
    {
        $this->actingAsUser($this->user);

        $response = $this->withHeaders([
            'Authorization' => 'Bearer ' . $this->token,
            'X-Business-Context' => $this->branch->business_id,
            'X-Branch-Context' => $this->branch->id,
        ])->postJson('/api/v1/customers', [
            'name' => 'Auto Code Customer',
            'phone' => '9876543240',
            'address' => '789 Main Street',
            'customer_type' => 'retail',
        ]);

        $response->assertStatus(201);

        $customer = Customer::where('phone', '9876543240')->first();
        $this->assertNotNull($customer->customer_code);
        $this->assertNotEmpty($customer->customer_code);
    }

    #[Test]
    public function retail_and_wholesale_customers_are_distinct()
    {
        $retailCustomer = $this->createCustomer($this->branch, [
            'customer_code' => 'CUST001',
            'name' => 'Retail Customer',
            'phone' => '9876543220',
            'address' => '123 Main Street',
            'customer_type' => 'retail',
            'is_active' => true,
        ]);

        $wholesaleCustomer = $this->createCustomer($this->branch, [
            'customer_code' => 'CUST002',
            'name' => 'Wholesale Customer',
            'phone' => '9876543221',
            'address' => '124 Main Street',
            'customer_type' => 'wholesale',
            'is_active' => true,
        ]);

        $this->assertEquals('retail', $retailCustomer->customer_type);
        $this->assertEquals('wholesale', $wholesaleCustomer->customer_type);
    }
}

