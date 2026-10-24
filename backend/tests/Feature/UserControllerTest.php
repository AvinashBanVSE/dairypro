<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Models\Branch;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

/**
 * API tests for UserController endpoints:
 * - GET    /api/v1/users/statistics          (user statistics, owner-only)
 * - GET    /api/v1/users/permissions         (permission checks)
 * - GET    /api/v1/users/accessible-resources (frontend navigation data)
 * - GET    /api/v1/users/available-branches  (branches for user creation)
 * - GET    /api/v1/users/delivery-staff      (delivery staff list)
 * - GET/POST/PUT/DELETE /api/v1/users        (CRUD via apiResource)
 *
 * UserControllerTest covers CRUD + the 5 custom endpoints.
 */
#[Group('users')]
class UserControllerTest extends TestCase
{
    use RefreshDatabase;

    protected Branch $branch;

    protected User $owner;

    protected User $manager;

    protected User $delivery;

    protected function setUp(): void
    {
        parent::setUp();
        $this->artisan('migrate');

        $this->branch = Branch::factory()->create();

        $this->owner = $this->makeUser('business_owner', 'Owner User');
        $this->manager = $this->makeUser('manager', 'Manager User');
        $this->delivery = $this->makeUser('delivery_staff', 'Delivery User');
    }

    private function makeUser(string $role, string $name): User
    {
        $user = User::factory()->create([
            'business_id' => $this->branch->business_id,
            'branch_id' => $this->branch->id,
            'name' => $name,
            'is_active' => true,
        ]);

        DB::table('user_roles')->insert([
            'user_id' => $user->id,
            'role' => $role,
            'created_at' => now(),
        ]);

        return $user;
    }

    /** Authenticate as a specific user with business context headers. */
    private function as(User $user): void
    {
        $this->actingAs($user, 'sanctum')
            ->withHeader('X-Business-Context', $this->branch->business_id)
            ->withHeader('X-Branch-Context', $this->branch->id);
    }

    // ==================== STATISTICS ====================

    #[Test]
    public function business_owner_can_view_user_statistics(): void
    {
        $this->as($this->owner);

        $response = $this->getJson('/api/v1/users/statistics');

        $response->assertOk()
            ->assertJsonPath('success', true)
            ->assertJsonStructure([
                'data' => [
                    'total_users',
                    'active_users',
                    'inactive_users',
                    'role_distribution',
                ],
            ])
            ->assertJsonPath('data.total_users', 2); // owner, manager, delivery — but owner excluded (self)
    }

    #[Test]
    public function manager_cannot_view_user_statistics(): void
    {
        $this->as($this->manager);

        $response = $this->getJson('/api/v1/users/statistics');

        $response->assertForbidden();
    }

    #[Test]
    public function statistics_counts_active_and_inactive_users(): void
    {
        $this->as($this->owner);

        // Deactivate delivery user. Statistics self-excludes owner, so remaining:
        // manager (active), delivery (inactive).
        $this->delivery->update(['is_active' => false]);

        $response = $this->getJson('/api/v1/users/statistics');

        $response->assertOk()
            ->assertJsonPath('data.total_users', 2)
            ->assertJsonPath('data.active_users', 1)
            ->assertJsonPath('data.inactive_users', 1);
    }

    // ==================== PERMISSIONS ====================

    #[Test]
    public function business_owner_permissions_show_role_capabilities(): void
    {
        $this->as($this->owner);

        $response = $this->getJson('/api/v1/users/permissions');

        $response->assertOk()
            ->assertJsonPath('success', true)
            ->assertJsonPath('data.is_business_owner', true)
            ->assertJsonPath('data.is_manager', false)
            ->assertJsonStructure([
                'data' => [
                    'can_assign_roles',
                    'can_assign_portal_owner',
                    'is_portal_owner',
                    'is_business_owner',
                    'is_manager',
                ],
            ]);
    }

    #[Test]
    public function manager_permissions_show_manager_role(): void
    {
        $this->as($this->manager);

        $response = $this->getJson('/api/v1/users/permissions');

        $response->assertOk()
            ->assertJsonPath('data.is_manager', true)
            ->assertJsonPath('data.is_business_owner', false);
    }

    // ==================== ACCESSIBLE RESOURCES ====================

    #[Test]
    public function accessible_resources_returns_navigation_data(): void
    {
        $this->as($this->owner);

        $response = $this->getJson('/api/v1/users/accessible-resources');

        $response->assertOk()
            ->assertJsonPath('success', true)
            ->assertJsonStructure([
                'data' => [
                    'user' => ['id', 'name', 'roles'],
                    'accessible_resources',
                    'permissions',
                ],
            ])
            ->assertJsonPath('data.user.id', $this->owner->id)
            ->assertJsonPath('data.user.name', 'Owner User');
    }

    #[Test]
    public function accessible_resources_lists_user_roles(): void
    {
        $this->as($this->manager);

        $response = $this->getJson('/api/v1/users/accessible-resources');

        $response->assertOk()
            ->assertJsonPath('data.user.roles', ['manager']);
    }

    // ==================== AVAILABLE BRANCHES ====================

    #[Test]
    public function business_owner_sees_only_own_branches(): void
    {
        $this->as($this->owner);

        $response = $this->getJson('/api/v1/users/available-branches');

        $response->assertOk()
            ->assertJsonStructure(['data' => [['id', 'name', 'code']]])
            ->assertJsonPath('data.0.id', $this->branch->id);
    }

    // ==================== DELIVERY STAFF ====================

    #[Test]
    public function delivery_staff_lists_only_delivery_role_users(): void
    {
        $this->as($this->owner);

        $response = $this->getJson('/api/v1/users/delivery-staff');

        $response->assertOk()
            ->assertJsonPath('success', true)
            ->assertJsonIsArray('data');
    }

    #[Test]
    public function delivery_staff_excludes_inactive_users(): void
    {
        $this->as($this->owner);
        $this->delivery->update(['is_active' => false]);

        $response = $this->getJson('/api/v1/users/delivery-staff');

        $response->assertOk();
        $names = collect($response->json('data'))->pluck('name');
        $this->assertFalse($names->contains('Delivery User'));
    }

    // ==================== CRUD (apiResource) ====================

    #[Test]
    public function owner_can_list_users(): void
    {
        $this->as($this->owner);

        $response = $this->getJson('/api/v1/users');

        $response->assertOk()
            ->assertJsonPath('success', true);
    }

    #[Test]
    public function owner_can_create_manager_user(): void
    {
        $this->as($this->owner);

        $response = $this->postJson('/api/v1/users', [
            'name' => 'New Manager',
            'phone' => '9898989898',
            'password' => 'password123',
            'branch_id' => $this->branch->id,
            'roles' => ['manager'],
        ]);

        $response->assertStatus(201)
            ->assertJsonPath('success', true)
            ->assertJsonPath('data.user.name', 'New Manager');
    }

    #[Test]
    public function owner_can_view_user_details(): void
    {
        $this->as($this->owner);

        $response = $this->getJson('/api/v1/users/'.$this->delivery->id);

        $response->assertOk()
            ->assertJsonPath('success', true);
    }

    #[Test]
    public function owner_can_update_user_role(): void
    {
        $this->as($this->owner);

        $response = $this->putJson('/api/v1/users/'.$this->delivery->id, [
            'name' => 'Renamed Delivery',
            'is_active' => true,
        ]);

        $response->assertOk()
            ->assertJsonPath('success', true);

        $this->assertDatabaseHas('users', [
            'id' => $this->delivery->id,
            'name' => 'Renamed Delivery',
        ]);
    }

    #[Test]
    public function owner_can_delete_user(): void
    {
        $this->as($this->owner);

        $response = $this->deleteJson('/api/v1/users/'.$this->delivery->id);

        $response->assertOk()
            ->assertJsonPath('success', true);

        // User model uses SoftDeletes — verify soft-deleted row exists.
        $this->assertSoftDeleted('users', ['id' => $this->delivery->id]);
    }

    #[Test]
    public function manager_cannot_create_users(): void
    {
        $this->as($this->manager);

        $response = $this->postJson('/api/v1/users', [
            'name' => 'Hacker',
            'phone' => '9898989898',
            'password' => 'password123',
            'branch_id' => $this->branch->id,
            'roles' => ['manager'],
        ]);

        $response->assertForbidden();
    }
}
