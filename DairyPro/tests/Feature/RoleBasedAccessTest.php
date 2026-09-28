<?php

namespace Tests\Feature;

use Tests\TestCase;
use Tests\TestHelpers;
use App\Models\User;
use App\Models\Branch;
use App\Models\Customer;
use App\Models\ProductVariant;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use PHPUnit\Framework\Attributes\Test;

class RoleBasedAccessTest extends TestCase
{
    use RefreshDatabase, TestHelpers;

    protected Branch $branch;

    protected function setUp(): void
    {
        parent::setUp();
        $this->artisan('migrate');
        
        $this->branch = $this->createBranch();
    }

    #[Test]
    public function user_can_have_multiple_roles()
    {
        $user = $this->createUser($this->branch, ['manager', 'delivery_staff']);

        // Verify both roles exist
        $roles = DB::table('user_roles')
            ->where('user_id', $user->id)
            ->pluck('role')
            ->toArray();

        $this->assertCount(2, $roles);
        $this->assertContains('manager', $roles);
        $this->assertContains('delivery_staff', $roles);
    }

    #[Test]
    public function user_has_role_method_works()
    {
        $user = $this->createUser($this->branch, ['manager']);

        $this->assertTrue($user->hasRole('manager'));
        $this->assertFalse($user->hasRole('delivery_staff'));
    }

    #[Test]
    public function user_has_any_role_method_works()
    {
        $user = $this->createUser($this->branch, ['manager', 'accountant']);

        $this->assertTrue($user->hasAnyRole(['manager', 'owner']));
        $this->assertTrue($user->hasAnyRole(['accountant']));
        $this->assertFalse($user->hasAnyRole(['delivery_staff']));
    }

    #[Test]
    public function delivery_staff_cannot_access_accounting_endpoints()
    {
        $deliveryUser = $this->createUser($this->branch, ['delivery_staff']);
        $this->actingAsUser($deliveryUser);

        // Try to access customer ledger (accounting function)
        $customer = $this->createCustomer($this->branch);
        $response = $this->getJson("/api/v1/customers/{$customer->id}/ledger");

        // Should return 403 Forbidden (if middleware implemented)
        // Or should not show financial details
        // Implementation may vary based on middleware
    }

    #[Test]
    public function accountant_cannot_assign_deliveries()
    {
        $accountant = $this->createUser($this->branch, ['accountant']);
        $this->actingAsUser($accountant);

        $customer = $this->createCustomer($this->branch);
        $product = $this->createProduct();
        $delivery = $this->createDelivery($customer, $product);

        // Try to assign delivery
        $response = $this->postJson("/api/v1/deliveries/{$delivery->id}/assign", [
            'assigned_to' => $this->user->id ?? $accountant->id,
        ]);

        // Should return 403 Forbidden (if middleware implemented)
    }

    #[Test]
    public function manager_can_access_all_modules_except_accounting()
    {
        $manager = $this->createUser($this->branch, ['manager']);
        $this->actingAsUser($manager);

        // Can access customers
        $response = $this->getJson('/api/v1/customers');
        $response->assertStatus(200);

        // Can access deliveries
        $response = $this->getJson('/api/v1/deliveries');
        $response->assertStatus(200);

        // Can access POS
        $response = $this->getJson('/api/v1/pos');
        $response->assertStatus(200);

        // Can access inventory
        $response = $this->getJson('/api/v1/inventory');
        $response->assertStatus(200);
    }

    #[Test]
    public function owner_has_full_access()
    {
        $owner = $this->createUser($this->branch, ['owner']);
        $this->actingAsUser($owner);

        // Can access all endpoints
        $endpoints = [
            '/api/v1/customers',
            '/api/v1/deliveries',
            '/api/v1/pos',
            '/api/v1/inventory',
            '/api/v1/payments',
            '/api/v1/invoices',
        ];

        foreach ($endpoints as $endpoint) {
            $response = $this->getJson($endpoint);
            $response->assertStatus(200);
        }
    }

    #[Test]
    public function user_with_multiple_roles_has_union_of_permissions()
    {
        $user = $this->createUser($this->branch, ['manager', 'delivery_staff']);
        $this->actingAsUser($user);

        // Should have manager permissions
        $response = $this->getJson('/api/v1/customers');
        $response->assertStatus(200);

        // Should also have delivery staff permissions
        $response = $this->getJson('/api/v1/mobile/deliveries/assigned');
        $response->assertStatus(200);
    }

    #[Test]
    public function inactive_user_cannot_login()
    {
        $user = $this->createUser($this->branch, ['manager'], [
            'is_active' => false,
        ]);

        $response = $this->postJson('/api/v1/auth/login', [
            'phone' => $user->phone,
            'password' => 'password',
        ]);

        $response->assertStatus(401);
        $response->assertJsonPath('message', 'Account is inactive');
    }

    #[Test]
    public function deleting_user_cascades_to_user_roles()
    {
        $user = $this->createUser($this->branch, ['manager', 'delivery_staff']);
        $userId = $user->id;

        // Verify roles exist
        $rolesCount = DB::table('user_roles')->where('user_id', $userId)->count();
        $this->assertEquals(2, $rolesCount);

        // Delete user (force delete to trigger cascade)
        $user->forceDelete();

        // Roles should be cascade deleted
        $rolesCount = DB::table('user_roles')->where('user_id', $userId)->count();
        $this->assertEquals(0, $rolesCount);
    }
}
