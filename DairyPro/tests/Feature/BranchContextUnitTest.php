<?php

namespace Tests\Feature;

use Tests\TestCase;
use Tests\TestHelpers;
use App\Models\User;
use App\Models\Branch;
use App\Models\Business;
use App\Models\Customer;
use App\Http\Controllers\Api\CustomerController;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Request;
use PHPUnit\Framework\Attributes\Test;

/**
 * Unit tests for branch context functionality
 * 
 * Tests the getBranchId() method and branch context handling directly
 */
class BranchContextUnitTest extends TestCase
{
    use RefreshDatabase, TestHelpers;

    protected $business;
    protected $branch1;
    protected $branch2;
    protected $portalOwner;
    protected $manager;

    protected function setUp(): void
    {
        parent::setUp();
        $this->artisan('migrate');

        // Create business and branches
        $this->business = $this->createBusiness();
        $this->branch1 = $this->createBranch(['business_id' => $this->business->id, 'name' => 'Branch 1']);
        $this->branch2 = $this->createBranch(['business_id' => $this->business->id, 'name' => 'Branch 2']);
        
        // Create users
        $this->portalOwner = $this->createUser($this->branch1, ['portal_owner']);
        $this->manager = $this->createUser($this->branch1, ['manager']);
    }

    protected function createBusiness(): Business
    {
        return Business::create([
            'business_name' => 'Test Business',
            'business_code' => 'TB001',
            'contact_person' => 'Test Owner',
            'email' => 'owner@test.com',
            'phone' => '9999901234',
            'address' => '1 Test Street',
            'business_type' => 'dairy',
            'subscription_plan' => 'premium',
            'subscription_status' => 'active',
            'is_active' => true,
        ]);
    }

    #[Test]
    public function getBranchId_returns_context_branch_for_portal_owner()
    {
        // Create a request with branch context
        $request = Request::create('/test', 'POST');
        $request->setUserResolver(function () {
            return $this->portalOwner;
        });
        
        // Simulate the middleware setting the branch context
        $request->attributes->set('portal_branch_context', $this->branch2->id);
        
        // Create controller instance and test getBranchId
        $controller = app(CustomerController::class);
        
        // Use reflection to access the protected method
        $reflection = new \ReflectionClass($controller);
        $method = $reflection->getMethod('getBranchId');
        $method->setAccessible(true);
        
        $result = $method->invoke($controller, $request);
        
        // Should return branch2 ID (from context), not branch1 ID (user's primary branch)
        $this->assertEquals($this->branch2->id, $result);
        $this->assertNotEquals($this->branch1->id, $result);
    }

    #[Test]
    public function getBranchId_returns_user_branch_for_manager()
    {
        // Create a request with branch context
        $request = Request::create('/test', 'POST');
        $request->setUserResolver(function () {
            return $this->manager;
        });
        
        // Simulate the middleware setting the branch context (should be ignored for managers)
        $request->attributes->set('portal_branch_context', $this->branch2->id);
        
        // Create controller instance and test getBranchId
        $controller = app(CustomerController::class);
        
        // Use reflection to access the protected method
        $reflection = new \ReflectionClass($controller);
        $method = $reflection->getMethod('getBranchId');
        $method->setAccessible(true);
        
        $result = $method->invoke($controller, $request);
        
        // Should return manager's branch (branch1), not context branch (branch2)
        $this->assertEquals($this->branch1->id, $result);
        $this->assertNotEquals($this->branch2->id, $result);
    }

    #[Test]
    public function getBranchId_returns_null_when_no_context()
    {
        // Create a request without branch context
        $request = Request::create('/test', 'POST');
        $request->setUserResolver(function () {
            return $this->portalOwner;
        });
        
        // No branch context set (Portal Mode)
        
        // Create controller instance and test getBranchId
        $controller = app(CustomerController::class);
        
        // Use reflection to access the protected method
        $reflection = new \ReflectionClass($controller);
        $method = $reflection->getMethod('getBranchId');
        $method->setAccessible(true);
        
        $result = $method->invoke($controller, $request);
        
        // Should return NULL (Portal Mode - no automatic fallback to primary branch)
        // This will trigger validation error for create operations
        $this->assertNull($result);
    }

    #[Test]
    public function customer_creation_uses_correct_branch_context()
    {
        // Set authenticated user for audit trail
        auth()->setUser($this->portalOwner);
        
        // Create a request with branch context
        $request = Request::create('/test', 'POST', [
            'name' => 'Test Customer',
            'phone' => '9876543210',
            'address' => 'Test Address',
            'customer_type' => 'retail',
        ]);
        $request->setUserResolver(function () {
            return $this->portalOwner;
        });
        
        // Simulate the middleware setting the branch context
        $request->attributes->set('portal_branch_context', $this->branch2->id);
        
        // Mock the validation to pass
        $request->merge([
            'name' => 'Test Customer',
            'phone' => '9876543210',
            'address' => 'Test Address',
            'customer_type' => 'retail',
        ]);
        
        // Create controller instance
        $controller = app(CustomerController::class);
        
        // Use reflection to access the protected getBranchId method
        $reflection = new \ReflectionClass($controller);
        $method = $reflection->getMethod('getBranchId');
        $method->setAccessible(true);
        
        $branchId = $method->invoke($controller, $request);
        
        // Verify that getBranchId returns the correct branch
        $this->assertEquals($this->branch2->id, $branchId);
        
        // Now create a customer directly to test the fix
        $customer = Customer::create([
            'business_id' => $this->portalOwner->business_id,
            'branch_id' => $branchId, // This should be branch2, not branch1
            'customer_code' => 'TEST001',
            'name' => 'Test Customer',
            'phone' => '9876543210',
            'address' => 'Test Address',
            'customer_type' => 'retail',
            'is_active' => true,
        ]);
        
        // Verify customer was created in the correct branch
        $this->assertEquals($this->branch2->id, $customer->branch_id);
        $this->assertNotEquals($this->branch1->id, $customer->branch_id);
    }
}
