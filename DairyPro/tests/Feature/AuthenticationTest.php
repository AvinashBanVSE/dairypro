<?php

namespace Tests\Feature;

use Tests\TestCase;
use Tests\TestHelpers;
use App\Models\User;
use App\Models\Branch;
use App\Models\UserRole;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use PHPUnit\Framework\Attributes\Test;

class AuthenticationTest extends TestCase
{
    use RefreshDatabase, TestHelpers;

    protected function setUp(): void
    {
        parent::setUp();
        $this->artisan('migrate');
    }

    #[Test]
    public function user_can_login_with_valid_credentials()
    {
        $branch = $this->createBranch();
        
        $user = User::create([
            'branch_id' => $branch->id,
            'business_id' => $branch->business_id,
            'name' => 'Test User',
            'phone' => '9876543210',
            'password' => bcrypt('password'),
            'is_active' => true,
        ]);

        DB::table('user_roles')->insert([
            'user_id' => $user->id,
            'role' => 'manager',
            'created_at' => now(),
        ]);

        $response = $this->postJson('/api/v1/auth/login', [
            'phone' => '9876543210',
            'password' => 'password',
        ]);

        $response->assertStatus(200)
                ->assertJsonStructure([
                    'success',
                    'data' => [
                        'user' => ['id', 'name', 'phone', 'roles'],
                        'token',
                    ],
                ]);

        $this->assertIsArray($response->json('data.user.roles'));
        $this->assertContains('manager', $response->json('data.user.roles'));
    }

    #[Test]
    public function user_with_multiple_roles_receives_all_roles_in_response()
    {
        $branch = $this->createBranch();

        $user = User::create([
            'branch_id' => $branch->id,
            'business_id' => $branch->business_id,
            'name' => 'Multi Role User',
            'phone' => '9876543211',
            'password' => bcrypt('password'),
            'is_active' => true,
        ]);

        // Assign multiple roles (Clarification #7)
        DB::table('user_roles')->insert([
            'user_id' => $user->id,
            'role' => 'manager',
            'created_at' => now(),
        ]);
        DB::table('user_roles')->insert([
            'user_id' => $user->id,
            'role' => 'delivery_staff',
            'created_at' => now(),
        ]);

        $response = $this->postJson('/api/v1/auth/login', [
            'phone' => '9876543211',
            'password' => 'password',
        ]);

        $response->assertStatus(200);
        
        $roles = $response->json('data.user.roles');
        $this->assertIsArray($roles);
        $this->assertCount(2, $roles);
        $this->assertContains('manager', $roles);
        $this->assertContains('delivery_staff', $roles);
    }

    #[Test]
    public function login_fails_with_invalid_credentials()
    {
        $response = $this->postJson('/api/v1/auth/login', [
            'phone' => '9876543210',
            'password' => 'wrongpassword',
        ]);

        $response->assertStatus(422); // ValidationException returns 422
    }

    #[Test]
    public function inactive_user_cannot_login()
    {
        $branch = $this->createBranch();

        $user = User::create([
            'branch_id' => $branch->id,
            'business_id' => $branch->business_id,
            'name' => 'Inactive User',
            'phone' => '9876543212',
            'password' => bcrypt('password'),
            'is_active' => false,
        ]);

        DB::table('user_roles')->insert([
            'user_id' => $user->id,
            'role' => 'manager',
            'created_at' => now(),
        ]);

        $response = $this->postJson('/api/v1/auth/login', [
            'phone' => '9876543212',
            'password' => 'password',
        ]);

        $response->assertStatus(401); // Inactive user returns 401
    }

    #[Test]
    public function authenticated_user_can_access_me_endpoint()
    {
        $branch = $this->createBranch();

        $user = User::create([
            'branch_id' => $branch->id,
            'business_id' => $branch->business_id,
            'name' => 'Test User',
            'phone' => '9876543210',
            'password' => bcrypt('password'),
            'is_active' => true,
        ]);

        DB::table('user_roles')->insert([
            'user_id' => $user->id,
            'role' => 'owner',
            'created_at' => now(),
        ]);

        $token = $user->createToken('test-token')->plainTextToken;

        $response = $this->withHeaders([
            'Authorization' => 'Bearer ' . $token,
        ])->getJson('/api/v1/auth/me');

        $response->assertStatus(200)
                ->assertJson([
                    'success' => true,
                    'data' => [
                        'user' => [
                            'id' => $user->id,
                            'name' => 'Test User',
                            'phone' => '9876543210',
                        ],
                    ],
                ]);
    }

    #[Test]
    public function user_can_logout()
    {
        $branch = $this->createBranch();

        $user = User::create([
            'branch_id' => $branch->id,
            'business_id' => $branch->business_id,
            'name' => 'Test User',
            'phone' => '9876543210',
            'password' => bcrypt('password'),
            'is_active' => true,
        ]);

        DB::table('user_roles')->insert([
            'user_id' => $user->id,
            'role' => 'owner',
            'created_at' => now(),
        ]);

        $token = $user->createToken('test-token')->plainTextToken;

        $response = $this->withHeaders([
            'Authorization' => 'Bearer ' . $token,
        ])->postJson('/api/v1/auth/logout');

        $response->assertStatus(200)
                ->assertJson([
                    'success' => true,
                    'message' => 'Logged out successfully',
                ]);

        // Verify token count decreased
        $this->assertCount(0, $user->tokens);
    }
}
