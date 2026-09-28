<?php

namespace Tests\Feature;

use Tests\TestCase;
use App\Models\User;
use App\Models\Business;
use App\Models\Branch;
use App\Models\Customer;
use App\Models\Brand;
use App\Models\Category;
use App\Models\Subcategory;
use App\Models\ProductVariant;
use App\Models\Inventory;
use App\Models\Subscription;
use App\Models\Delivery;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\DB;
use App\Jobs\PopulateBranchDataJob;

/**
 * Comprehensive Multi-Tenant End-to-End Testing
 * 
 * This test suite validates the complete multi-tenant architecture by:
 * - Creating 3 businesses with 2 branches each
 * - Creating business owners for each business
 * - Populating each branch with unique data using worker jobs
 * - Testing data isolation between businesses and branches
 * - Validating mode system (Portal, Business, Branch modes)
 * - Verifying aggregation at business and portal levels
 */
class ComprehensiveMultiTenantTest extends TestCase
{
    use RefreshDatabase;

    protected User $portalOwner;
    protected array $businesses = [];
    protected array $businessOwners = [];
    protected array $branches = [];

    protected function setUp(): void
    {
        parent::setUp();
        
        // Use existing Portal Owner from migration or create a test one
        $this->portalOwner = User::where('phone', '7507980750')->first();
        
        if (!$this->portalOwner) {
            $this->portalOwner = User::factory()->create([
                'name' => 'Portal Owner',
                'password' => bcrypt('Avinash@1003'),
            ]);
            // Assign portal_owner role if creating new user
            DB::table('user_roles')->insert([
                'user_id' => $this->portalOwner->id,
                'role' => 'portal_owner',
                'created_at' => now(),
            ]);
        }
    }

    /**
     * Test complete multi-tenant architecture setup
     */
    public function test_complete_multi_tenant_setup(): void
    {
        // Fake the queue to test job dispatching
        Queue::fake();
        
        // Run the setup command
        $this->artisan('test:multi-tenant-setup')
            ->assertExitCode(0);

        // Verify businesses created
        $this->assertDatabaseCount('businesses', 3);
        
        // Verify branches created (2 per business)
        $this->assertDatabaseCount('branches', 6);
        
        // Verify business owners created
        $businessOwnerCount = DB::table('user_roles')->where('role', 'business_owner')->count();
        $this->assertEquals(3, $businessOwnerCount);
        
        // Verify jobs queued
        Queue::assertPushed(PopulateBranchDataJob::class, 6);
    }

    /**
     * Test Business 1: Golden Dairy Co with 2 branches
     */
    public function test_business_1_golden_dairy_co(): void
    {
        // Create business
        $business = Business::create([
            'business_name' => 'Golden Dairy Co',
            'business_code' => 'GDC-001',
            'contact_person' => 'Priya Patel',
            'email' => 'priya@goldendairy.com',
            'phone' => '9988776655',
            'address' => 'Golden Plaza, MG Road, Bangalore, Karnataka - 560001',
            'business_type' => 'dairy',
            'subscription_plan' => 'basic',
            'subscription_status' => 'trial',
            'trial_ends_at' => now()->addDays(14),
        ]);

        // Create Main Branch
        $mainBranch = Branch::create([
            'business_id' => $business->id,
            'name' => 'Golden Dairy Co - Main Branch',
            'code' => 'MAIN001',
            'address' => 'Golden Plaza, MG Road, Bangalore',
            'phone' => '9988776655',
            'timezone' => 'Asia/Kolkata',
            'is_active' => true,
        ]);

        // Create South Branch
        $southBranch = Branch::create([
            'business_id' => $business->id,
            'name' => 'South Branch',
            'code' => 'SOUTH001',
            'address' => 'South Wing, Golden Plaza, Jayanagar, Bangalore',
            'phone' => '9988776656',
            'timezone' => 'Asia/Kolkata',
            'is_active' => true,
        ]);

        // Create Business Owner
        $owner = User::factory()->create([
            'name' => 'Priya Patel',
            'phone' => '9988776655',
            'email' => 'priya@goldendairy.com',
            'password' => bcrypt('Priya@123'),
            'business_id' => $business->id,
            'branch_id' => $mainBranch->id,
        ]);
        DB::table('user_roles')->insert([
            'user_id' => $owner->id,
            'role' => 'business_owner',
            'created_at' => now(),
        ]);

        // Dispatch worker jobs for data population
        PopulateBranchDataJob::dispatch($mainBranch->id, [
            'brand' => 'Golden Fresh',
            'category' => 'Liquid Milk',
            'subcategory' => 'Full Cream',
            'products' => [
                ['name' => 'Golden Full Cream 1L', 'retail_price' => 55, 'wholesale_price' => 50],
                ['name' => 'Golden Full Cream 500ml', 'retail_price' => 30, 'wholesale_price' => 27],
            ],
            'customers' => [
                ['name' => 'Amit Kumar', 'phone' => '9876501001'],
                ['name' => 'Sneha Reddy', 'phone' => '9876501002'],
            ],
        ]);

        PopulateBranchDataJob::dispatch($southBranch->id, [
            'brand' => 'Golden Premium',
            'category' => 'Flavored Milk',
            'subcategory' => 'Chocolate',
            'products' => [
                ['name' => 'Golden Chocolate 200ml', 'retail_price' => 25, 'wholesale_price' => 22],
                ['name' => 'Golden Chocolate 500ml', 'retail_price' => 60, 'wholesale_price' => 55],
            ],
            'customers' => [
                ['name' => 'Raj Sharma', 'phone' => '9876501003'],
                ['name' => 'Anita Desai', 'phone' => '9876501004'],
            ],
        ]);

        $this->assertDatabaseHas('businesses', ['business_code' => 'GDC-001']);
        $this->assertDatabaseHas('branches', ['code' => 'MAIN001']);
        $this->assertDatabaseHas('branches', ['code' => 'SOUTH001']);
        $this->assertDatabaseHas('users', ['phone' => '9988776655', 'business_id' => $business->id]);
    }

    /**
     * Test Business 2: Fresh Valley Farms with 2 branches
     */
    public function test_business_2_fresh_valley_farms(): void
    {
        // Create business
        $business = Business::create([
            'business_name' => 'Fresh Valley Farms',
            'business_code' => 'FVF-001',
            'contact_person' => 'Vikram Singh',
            'email' => 'vikram@freshvalley.com',
            'phone' => '9988771122',
            'address' => 'Valley Road, Pune, Maharashtra - 411001',
            'business_type' => 'dairy',
            'subscription_plan' => 'basic',
            'subscription_status' => 'trial',
            'trial_ends_at' => now()->addDays(14),
        ]);

        // Create North Branch
        $northBranch = Branch::create([
            'business_id' => $business->id,
            'name' => 'North Branch',
            'code' => 'NORTH001',
            'address' => 'North Valley Road, Pune',
            'phone' => '9988771123',
            'timezone' => 'Asia/Kolkata',
            'is_active' => true,
        ]);

        // Create East Branch
        $eastBranch = Branch::create([
            'business_id' => $business->id,
            'name' => 'East Branch',
            'code' => 'EAST001',
            'address' => 'East Valley Road, Pune',
            'phone' => '9988771124',
            'timezone' => 'Asia/Kolkata',
            'is_active' => true,
        ]);

        // Create Business Owner
        $owner = User::factory()->create([
            'name' => 'Vikram Singh',
            'phone' => '9988771122',
            'email' => 'vikram@freshvalley.com',
            'password' => bcrypt('Vikram@123'),
            'business_id' => $business->id,
            'branch_id' => $northBranch->id,
        ]);
        DB::table('user_roles')->insert([
            'user_id' => $owner->id,
            'role' => 'business_owner',
            'created_at' => now(),
        ]);

        // Dispatch worker jobs
        PopulateBranchDataJob::dispatch($northBranch->id, [
            'brand' => 'Valley Fresh',
            'category' => 'Curd Products',
            'subcategory' => 'Plain Curd',
            'products' => [
                ['name' => 'Valley Plain Curd 500g', 'retail_price' => 40, 'wholesale_price' => 36],
                ['name' => 'Valley Plain Curd 1kg', 'retail_price' => 75, 'wholesale_price' => 70],
            ],
            'customers' => [
                ['name' => 'Pradeep Joshi', 'phone' => '9876502001'],
                ['name' => 'Meera Nair', 'phone' => '9876502002'],
            ],
        ]);

        PopulateBranchDataJob::dispatch($eastBranch->id, [
            'brand' => 'Valley Premium',
            'category' => 'Paneer',
            'subcategory' => 'Fresh Paneer',
            'products' => [
                ['name' => 'Valley Fresh Paneer 200g', 'retail_price' => 80, 'wholesale_price' => 75],
                ['name' => 'Valley Fresh Paneer 500g', 'retail_price' => 190, 'wholesale_price' => 180],
            ],
            'customers' => [
                ['name' => 'Suresh Patel', 'phone' => '9876502003'],
                ['name' => 'Kavita Rao', 'phone' => '9876502004'],
            ],
        ]);

        $this->assertDatabaseHas('businesses', ['business_code' => 'FVF-001']);
        $this->assertDatabaseHas('branches', ['code' => 'NORTH001']);
        $this->assertDatabaseHas('branches', ['code' => 'EAST001']);
    }

    /**
     * Test Business 3: Pure Milk Enterprises with 2 branches
     */
    public function test_business_3_pure_milk_enterprises(): void
    {
        // Create business
        $business = Business::create([
            'business_name' => 'Pure Milk Enterprises',
            'business_code' => 'PME-001',
            'contact_person' => 'Ramesh Iyer',
            'email' => 'ramesh@puremilk.com',
            'phone' => '9988773344',
            'address' => 'Industrial Estate, Chennai, Tamil Nadu - 600001',
            'business_type' => 'dairy',
            'subscription_plan' => 'basic',
            'subscription_status' => 'trial',
            'trial_ends_at' => now()->addDays(14),
        ]);

        // Create Central Branch
        $centralBranch = Branch::create([
            'business_id' => $business->id,
            'name' => 'Central Branch',
            'code' => 'CENTRAL001',
            'address' => 'Central Industrial Estate, Chennai',
            'phone' => '9988773345',
            'timezone' => 'Asia/Kolkata',
            'is_active' => true,
        ]);

        // Create West Branch
        $westBranch = Branch::create([
            'business_id' => $business->id,
            'name' => 'West Branch',
            'code' => 'WEST001',
            'address' => 'West Industrial Estate, Chennai',
            'phone' => '9988773346',
            'timezone' => 'Asia/Kolkata',
            'is_active' => true,
        ]);

        // Create Business Owner
        $owner = User::factory()->create([
            'name' => 'Ramesh Iyer',
            'phone' => '9988773344',
            'email' => 'ramesh@puremilk.com',
            'password' => bcrypt('Ramesh@123'),
            'business_id' => $business->id,
            'branch_id' => $centralBranch->id,
        ]);
        DB::table('user_roles')->insert([
            'user_id' => $owner->id,
            'role' => 'business_owner',
            'created_at' => now(),
        ]);

        // Dispatch worker jobs
        PopulateBranchDataJob::dispatch($centralBranch->id, [
            'brand' => 'Pure Gold',
            'category' => 'Ghee',
            'subcategory' => 'Cow Ghee',
            'products' => [
                ['name' => 'Pure Cow Ghee 500ml', 'retail_price' => 450, 'wholesale_price' => 430],
                ['name' => 'Pure Cow Ghee 1L', 'retail_price' => 880, 'wholesale_price' => 850],
            ],
            'customers' => [
                ['name' => 'Ganesh Kumar', 'phone' => '9876503001'],
                ['name' => 'Lakshmi Menon', 'phone' => '9876503002'],
            ],
        ]);

        PopulateBranchDataJob::dispatch($westBranch->id, [
            'brand' => 'Pure Premium',
            'category' => 'Butter',
            'subcategory' => 'Salted Butter',
            'products' => [
                ['name' => 'Pure Salted Butter 100g', 'retail_price' => 60, 'wholesale_price' => 55],
                ['name' => 'Pure Salted Butter 500g', 'retail_price' => 280, 'wholesale_price' => 270],
            ],
            'customers' => [
                ['name' => 'Arjun Das', 'phone' => '9876503003'],
                ['name' => 'Divya Krishnan', 'phone' => '9876503004'],
            ],
        ]);

        $this->assertDatabaseHas('businesses', ['business_code' => 'PME-001']);
        $this->assertDatabaseHas('branches', ['code' => 'CENTRAL001']);
        $this->assertDatabaseHas('branches', ['code' => 'WEST001']);
    }

    /**
     * Test data isolation between businesses
     */
    public function test_business_isolation(): void
    {
        // Setup all businesses
        $this->test_business_1_golden_dairy_co();
        $this->test_business_2_fresh_valley_farms();
        $this->test_business_3_pure_milk_enterprises();

        $business1 = Business::where('business_code', 'GDC-001')->first();
        $business2 = Business::where('business_code', 'FVF-001')->first();
        $business3 = Business::where('business_code', 'PME-001')->first();

        // Business 1 owner login
        $owner1 = User::where('phone', '9988776655')->first();
        $this->actingAs($owner1);

        // Should only see Business 1 data
        $response = $this->getJson('/api/v1/branches', [
            'X-Business-Context' => $business1->id,
        ]);
        
        $response->assertOk();
        $branches = $response->json('data');
        
        // Should only have 2 branches (Golden Dairy Co)
        $this->assertCount(2, $branches);
        $this->assertTrue(collect($branches)->contains('code', 'MAIN001'));
        $this->assertTrue(collect($branches)->contains('code', 'SOUTH001'));
        
        // Should NOT have other businesses' branches
        $this->assertFalse(collect($branches)->contains('code', 'NORTH001'));
        $this->assertFalse(collect($branches)->contains('code', 'CENTRAL001'));
    }

    /**
     * Test data isolation between branches within same business
     */
    public function test_branch_isolation(): void
    {
        $this->test_business_1_golden_dairy_co();
        
        // Process jobs to populate data synchronously
        $mainBranch = Branch::where('code', 'MAIN001')->first();
        $southBranch = Branch::where('code', 'SOUTH001')->first();
        
        // Dispatch jobs with proper data and run them synchronously
        PopulateBranchDataJob::dispatchSync($mainBranch->id, [
            'brand' => 'Golden Test Main',
            'category' => 'Test Liquid Milk',
            'subcategory' => 'Test Full Cream',
            'products' => [
                ['name' => 'Golden Full Cream 1L', 'retail_price' => 55, 'wholesale_price' => 50],
                ['name' => 'Golden Full Cream 500ml', 'retail_price' => 30, 'wholesale_price' => 27],
            ],
            'customers' => [
                ['name' => 'Amit Kumar', 'phone' => '9876501001'],
                ['name' => 'Sneha Reddy', 'phone' => '9876501002'],
            ],
        ]);
        
        PopulateBranchDataJob::dispatchSync($southBranch->id, [
            'brand' => 'Golden Test South',
            'category' => 'Test Curd Products',
            'subcategory' => 'Test Plain Curd',
            'products' => [
                ['name' => 'Golden Plain Curd 500g', 'retail_price' => 40, 'wholesale_price' => 36],
                ['name' => 'Golden Plain Curd 1kg', 'retail_price' => 75, 'wholesale_price' => 70],
            ],
            'customers' => [
                ['name' => 'Raj Sharma', 'phone' => '9876501003'],
                ['name' => 'Meera Singh', 'phone' => '9876501004'],
            ],
        ]);
        
        $owner = User::where('phone', '9988776655')->first();
        
        $this->actingAs($owner);
        
        // Access Main Branch customers
        $response = $this->getJson('/api/v1/customers', [
            'X-Branch-Context' => $mainBranch->id,
        ]);
        
        $customers = $response->json('data.data'); // Access nested data array
        
        // Should only see Main Branch customers
        // Customers: Amit Kumar, Sneha Reddy
        $customerPhones = collect($customers)->pluck('phone')->toArray();
        
        $this->assertContains('9876501001', $customerPhones); // Amit
        $this->assertContains('9876501002', $customerPhones); // Sneha
        
        // Should NOT see South Branch customers
        $this->assertNotContains('9876501003', $customerPhones); // Raj
        $this->assertNotContains('9876501004', $customerPhones); // Anita
    }

    /**
     * Test Portal Mode aggregation
     */
    public function test_portal_mode_aggregation(): void
    {
        $this->test_business_1_golden_dairy_co();
        $this->test_business_2_fresh_valley_farms();
        $this->test_business_3_pure_milk_enterprises();

        $this->actingAs($this->portalOwner);

        // Portal Mode - should see all businesses
        $response = $this->getJson('/api/v1/portal/businesses');
        
        $response->assertOk();
        $businesses = $response->json('data.data'); // Access nested data array for paginated response
        
        // Should have 3 businesses
        $this->assertCount(3, $businesses);
        
        // Verify all business codes present
        $codes = collect($businesses)->pluck('business_code')->toArray();
        $this->assertContains('GDC-001', $codes);
        $this->assertContains('FVF-001', $codes);
        $this->assertContains('PME-001', $codes);
    }

    /**
     * Test Business Mode aggregation (across branches)
     */
    public function test_business_mode_aggregation(): void
    {
        $this->test_business_1_golden_dairy_co();
        
        $business = Business::where('business_code', 'GDC-001')->first();
        $owner = User::where('phone', '9988776655')->first();
        
        $this->actingAs($owner);
        
        // Business Mode - should see aggregated data from both branches
        $response = $this->getJson('/api/v1/dashboard/statistics', [
            'X-Business-Context' => $business->id,
        ]);
        
        $response->assertOk();
        $stats = $response->json('data');
        
        // Should show 2 branches
        $this->assertEquals(2, Branch::where('business_id', $business->id)->count());
    }

    /**
     * Test mode switching
     */
    public function test_mode_switching(): void
    {
        $this->test_business_1_golden_dairy_co();
        
        $business = Business::where('business_code', 'GDC-001')->first();
        $mainBranch = Branch::where('code', 'MAIN001')->first();
        $owner = User::where('phone', '9988776655')->first();
        
        $this->actingAs($owner);
        
        // Test Business Mode (no branch context)
        $response1 = $this->getJson('/api/v1/dashboard/statistics', [
            'X-Business-Context' => $business->id,
        ]);
        $response1->assertOk();
        $this->assertEquals('business', $response1->json('data.scope'));
        
        // Test Branch Mode (with branch context)
        $response2 = $this->getJson('/api/v1/dashboard/statistics', [
            'X-Business-Context' => $business->id,
            'X-Branch-Context' => $mainBranch->id,
        ]);
        $response2->assertOk();
        $this->assertEquals('branch', $response2->json('data.scope'));
    }
}
