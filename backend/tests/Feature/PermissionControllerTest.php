<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Models\Branch;
use App\Models\Business;
use App\Models\User;
use App\Models\UserPermission;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

/**
 * API tests for the Permission endpoints:
 * - GET   /api/v1/permissions/resources
 * - GET   /api/v1/permissions/resources/{resource}
 * - GET   /api/v1/permissions/users/{user}
 * - POST  /api/v1/permissions/users/{user}/grant
 * - POST  /api/v1/permissions/users/{user}/revoke
 * - POST  /api/v1/permissions/users/{user}/deny
 * - POST  /api/v1/permissions/users/{user}/clear-denial
 * - POST  /api/v1/permissions/users/{user}/bulk-grant
 *
 * These routes are covered by no other test file (previously 0/8).
 */
#[Group('permissions')]
class PermissionControllerTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->artisan('migrate');
    }

    private function createUserWithRole(string $role): User
    {
        $user = User::factory()->create([
            'business_id' => null,
            'branch_id' => null,
            'is_active' => true,
        ]);

        DB::table('user_roles')->insert([
            'user_id' => $user->id,
            'role' => $role,
            'created_at' => now(),
        ]);

        return $user;
    }

    private function createBusinessOwnerWithBranch(): array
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

        return [$owner, $branch];
    }

    #[Test]
    public function get_available_resources_lists_permission_catalog(): void
    {
        [$owner] = $this->createBusinessOwnerWithBranch();
        $this->actingAs($owner);

        $response = $this->getJson('/api/v1/permissions/resources');

        $response->assertOk()
            ->assertJsonPath('success', true);

        $resources = collect($response->json('data.resources'));
        $keys = $resources->pluck('key');

        // Core resources from config/permissions.php
        $this->assertTrue($keys->contains('customer'));
        $this->assertTrue($keys->contains('delivery'));
        $this->assertTrue($keys->contains('user'));
        $this->assertTrue($keys->contains('supplier'));
        $this->assertTrue($keys->contains('purchase_order'));
        $this->assertTrue($keys->contains('report'));

        // Each entry has a human label
        foreach ($resources as $resource) {
            $this->assertArrayHasKey('key', $resource);
            $this->assertArrayHasKey('label', $resource);
        }
    }

    #[Test]
    public function get_available_permissions_for_resource(): void
    {
        [$owner] = $this->createBusinessOwnerWithBranch();
        $this->actingAs($owner);

        $response = $this->getJson('/api/v1/permissions/resources/customer');

        $response->assertOk()
            ->assertJsonPath('success', true)
            ->assertJsonPath('data.resource', 'customer');

        $permissions = $response->json('data.permissions');

        $this->assertNotEmpty($permissions);

        foreach ($permissions as $permission) {
            $this->assertSame('customer', $permission['resource']);
            $this->assertArrayHasKey('action', $permission);
            $this->assertSame(
                "customer.{$permission['action']}",
                $permission['permission_string']
            );
        }
    }

    #[Test]
    public function get_available_permissions_for_unknown_resource_returns_empty(): void
    {
        [$owner] = $this->createBusinessOwnerWithBranch();
        $this->actingAs($owner);

        $response = $this->getJson('/api/v1/permissions/resources/unknown');

        $response->assertOk()
            ->assertJsonPath('success', true)
            ->assertJsonPath('data.resource', 'unknown')
            ->assertJsonPath('data.permissions', []);
    }

    #[Test]
    public function business_owner_can_grant_permission_to_user(): void
    {
        [$owner] = $this->createBusinessOwnerWithBranch();
        $this->actingAs($owner);

        $target = $this->createUserWithRole('manager');

        $response = $this->postJson("/api/v1/permissions/users/{$target->id}/grant", [
            'resource' => 'customer',
            'action' => 'viewAny',
        ]);

        $response->assertOk()
            ->assertJsonPath('success', true)
            ->assertJsonPath('data.permission.permission_string', 'customer.viewAny');

        $this->assertTrue(
            UserPermission::where('user_id', $target->id)
                ->where('permission', 'granted')
                ->where('resource', 'customer')
                ->where('action', 'viewAny')
                ->exists()
        );
    }

    #[Test]
    public function grant_replaces_existing_denial(): void
    {
        [$owner] = $this->createBusinessOwnerWithBranch();
        $this->actingAs($owner);

        $target = $this->createUserWithRole('manager');

        // First deny, then grant the same permission
        $this->postJson("/api/v1/permissions/users/{$target->id}/deny", [
            'resource' => 'delivery',
            'action' => 'view',
        ])->assertOk();

        $this->postJson("/api/v1/permissions/users/{$target->id}/grant", [
            'resource' => 'delivery',
            'action' => 'view',
        ])->assertOk();

        // Denial must be replaced by the grant
        $this->assertTrue(
            UserPermission::where('user_id', $target->id)
                ->where('permission', 'granted')
                ->where('resource', 'delivery')
                ->where('action', 'view')
                ->exists()
        );
        $this->assertFalse(
            UserPermission::where('user_id', $target->id)
                ->where('permission', 'denied')
                ->where('resource', 'delivery')
                ->where('action', 'view')
                ->exists()
        );
    }

    #[Test]
    public function revoke_permission_removes_grant(): void
    {
        [$owner] = $this->createBusinessOwnerWithBranch();
        $this->actingAs($owner);

        $target = $this->createUserWithRole('manager');

        // Grant first
        $this->postJson("/api/v1/permissions/users/{$target->id}/grant", [
            'resource' => 'customer',
            'action' => 'create',
        ])->assertOk();

        // Then revoke
        $response = $this->postJson("/api/v1/permissions/users/{$target->id}/revoke", [
            'resource' => 'customer',
            'action' => 'create',
        ]);

        $response->assertOk()
            ->assertJsonPath('success', true);

        $this->assertFalse(
            UserPermission::where('user_id', $target->id)
                ->where('permission', 'granted')
                ->where('resource', 'customer')
                ->where('action', 'create')
                ->exists()
        );
    }

    #[Test]
    public function revoke_non_existent_permission_returns_404(): void
    {
        [$owner] = $this->createBusinessOwnerWithBranch();
        $this->actingAs($owner);

        $target = $this->createUserWithRole('manager');

        $response = $this->postJson("/api/v1/permissions/users/{$target->id}/revoke", [
            'resource' => 'customer',
            'action' => 'view',
        ]);

        $response->assertStatus(404)
            ->assertJsonPath('success', false);
    }

    #[Test]
    public function deny_permission_creates_explicit_denial(): void
    {
        [$owner] = $this->createBusinessOwnerWithBranch();
        $this->actingAs($owner);

        $target = $this->createUserWithRole('manager');

        $response = $this->postJson("/api/v1/permissions/users/{$target->id}/deny", [
            'resource' => 'inventory',
            'action' => 'adjustStock',
        ]);

        $response->assertOk()
            ->assertJsonPath('success', true)
            ->assertJsonPath('data.permission.type', 'denied');

        $this->assertTrue(
            UserPermission::where('user_id', $target->id)
                ->where('permission', 'denied')
                ->where('resource', 'inventory')
                ->where('action', 'adjustStock')
                ->exists()
        );
    }

    #[Test]
    public function clear_denial_removes_explicit_denial(): void
    {
        [$owner] = $this->createBusinessOwnerWithBranch();
        $this->actingAs($owner);

        $target = $this->createUserWithRole('manager');

        // Create denial
        $this->postJson("/api/v1/permissions/users/{$target->id}/deny", [
            'resource' => 'inventory',
            'action' => 'adjustStock',
        ])->assertOk();

        // Clear it
        $response = $this->postJson("/api/v1/permissions/users/{$target->id}/clear-denial", [
            'resource' => 'inventory',
            'action' => 'adjustStock',
        ]);

        $response->assertOk()
            ->assertJsonPath('success', true);

        $this->assertFalse(
            UserPermission::where('user_id', $target->id)
                ->where('permission', 'denied')
                ->where('resource', 'inventory')
                ->where('action', 'adjustStock')
                ->exists()
        );
    }

    #[Test]
    public function clear_denial_when_none_exists_returns_404(): void
    {
        [$owner] = $this->createBusinessOwnerWithBranch();
        $this->actingAs($owner);

        $target = $this->createUserWithRole('manager');

        $response = $this->postJson("/api/v1/permissions/users/{$target->id}/clear-denial", [
            'resource' => 'inventory',
            'action' => 'adjustStock',
        ]);

        $response->assertStatus(404)
            ->assertJsonPath('success', false);
    }

    #[Test]
    public function bulk_grant_permissions(): void
    {
        [$owner] = $this->createBusinessOwnerWithBranch();
        $this->actingAs($owner);

        $target = $this->createUserWithRole('manager');

        $response = $this->postJson("/api/v1/permissions/users/{$target->id}/bulk-grant", [
            'permissions' => [
                ['resource' => 'customer', 'action' => 'viewAny'],
                ['resource' => 'customer', 'action' => 'create'],
                ['resource' => 'delivery', 'action' => 'view'],
            ],
        ]);

        $response->assertOk()
            ->assertJsonPath('success', true)
            ->assertJsonPath('data.granted_count', 3);

        $this->assertSame(
            3,
            UserPermission::where('user_id', $target->id)
                ->where('permission', 'granted')
                ->count()
        );
    }

    #[Test]
    public function permission_actions_require_validation(): void
    {
        [$owner] = $this->createBusinessOwnerWithBranch();
        $this->actingAs($owner);

        $target = $this->createUserWithRole('manager');

        // Missing action
        $this->postJson("/api/v1/permissions/users/{$target->id}/grant", [
            'resource' => 'customer',
        ])->assertStatus(422);

        // Missing resource
        $this->postJson("/api/v1/permissions/users/{$target->id}/deny", [
            'action' => 'view',
        ])->assertStatus(422);

        // Empty bulk list
        $this->postJson("/api/v1/permissions/users/{$target->id}/bulk-grant", [
            'permissions' => [],
        ])->assertStatus(422);
    }

    #[Test]
    public function manager_cannot_assign_permissions(): void
    {
        $manager = $this->createUserWithRole('manager');
        $this->actingAs($manager);

        $target = $this->createUserWithRole('delivery_staff');

        // assignRoles policy denies managers
        $this->postJson("/api/v1/permissions/users/{$target->id}/grant", [
            'resource' => 'customer',
            'action' => 'viewAny',
        ])->assertStatus(403);
    }

    #[Test]
    public function get_user_permissions_returns_granted_and_denied(): void
    {
        [$owner] = $this->createBusinessOwnerWithBranch();
        $this->actingAs($owner);

        $target = $this->createUserWithRole('manager');

        // Grant one and deny one
        $this->postJson("/api/v1/permissions/users/{$target->id}/grant", [
            'resource' => 'customer',
            'action' => 'viewAny',
        ])->assertOk();

        $this->postJson("/api/v1/permissions/users/{$target->id}/deny", [
            'resource' => 'inventory',
            'action' => 'viewAlerts',
        ])->assertOk();

        $response = $this->getJson("/api/v1/permissions/users/{$target->id}");

        $response->assertOk()
            ->assertJsonPath('success', true)
            ->assertJsonPath('data.user.id', $target->id);

        $permissions = $response->json('data.permissions');

        $strings = collect($permissions)->pluck('permission_string');
        $this->assertTrue($strings->contains('customer.viewAny'));
        $this->assertTrue($strings->contains('inventory.viewAlerts'));

        $types = collect($permissions)->pluck('permission');
        $this->assertTrue($types->contains('granted'));
        $this->assertTrue($types->contains('denied'));
    }

    #[Test]
    public function unauthenticated_request_is_rejected(): void
    {
        $target = $this->createUserWithRole('manager');

        $this->getJson('/api/v1/permissions/resources')
            ->assertStatus(401);
        $this->postJson("/api/v1/permissions/users/{$target->id}/grant", [
            'resource' => 'customer',
            'action' => 'viewAny',
        ])->assertStatus(401);
    }
}
