<?php

namespace Tests;

use App\Models\User;
use App\Models\Branch;
use App\Models\Business;
use App\Models\Customer;
use App\Models\Brand;
use App\Models\Category;
use App\Models\Subcategory;
use App\Models\ProductVariant;
use App\Models\ProductPrice;
use App\Models\Subscription;
use App\Models\Delivery;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Auth;
use Carbon\Carbon;

trait TestHelpers
{
    /**
     * Create a test branch
     */
    protected function createBranch(array $attributes = []): Branch
    {
        // Ensure we have a business_id
        $businessId = $attributes['business_id'] ?? null;
        if (!$businessId) {
            $businessId = DB::table('businesses')->insertGetId([
                'id' => DB::raw('uuid_generate_v7()'),
                'business_name' => 'Test Biz ' . rand(1000, 9999),
                'business_code' => 'TBZ' . rand(100, 999),
                'contact_person' => 'Test Owner',
                'email' => 'owner' . rand(1000, 9999) . '@test.com',
                'phone' => '9999901' . rand(100, 999),
                'address' => '1 Test Street',
                'business_type' => 'dairy',
                'subscription_plan' => 'premium',
                'subscription_status' => 'active',
                'is_active' => true,
                'created_at' => now(),
                'updated_at' => now(),
            ], 'id');
        }

        return Branch::create(array_merge([
            'name' => 'Test Branch',
            'code' => 'TB' . rand(100, 999),
            'address' => 'Test Address',
            'phone' => '9876543210',
            'timezone' => 'Asia/Kolkata',
            'is_active' => true,
            'business_id' => $businessId,
        ], $attributes));
    }

    /**
     * Create a test user with roles
     */
    protected function createUser(Branch $branch, array $roles = ['manager'], array $attributes = []): User
    {
        $user = User::create(array_merge([
            'branch_id' => $branch->id,
            'business_id' => $branch->business_id,
            'name' => 'Test User',
            'phone' => '9876' . rand(100000, 999999),
            'email' => 'test' . rand(1000, 9999) . '@test.com',
            'password' => bcrypt('password'),
            'is_active' => true,
        ], $attributes));

        foreach ($roles as $role) {
            // Map legacy test role 'owner' to modern role with full-access semantics
            if ($role === 'owner') {
                $role = 'portal_owner';
            }
            DB::table('user_roles')->insert([
                'user_id' => $user->id,
                'role' => $role,
                'created_at' => now(),
            ]);
        }

        return $user->fresh()->load('roles');
    }

    /**
     * Create a test customer
     */
    protected function createCustomer(Branch $branch, array $attributes = []): Customer
    {
        // Ensure an authenticated user exists for history logging
        // Skip if using token-based auth (actingAsUser() already set Auth::setUser())
        if (!Auth::id()) {
            $tempUser = User::create([
                'branch_id' => $branch->id,
                'business_id' => $branch->business_id,
                'name' => 'Test History User',
                'phone' => '99997' . rand(10000, 99999),
                'email' => 'history' . rand(1000, 9999) . '@test.com',
                'password' => bcrypt('password'),
                'is_active' => true,
            ]);
            DB::table('user_roles')->insert([
                'user_id' => $tempUser->id,
                'role' => 'manager',
                'created_at' => now(),
            ]);
            // Use setUser instead of login to avoid session conflicts
            Auth::setUser($tempUser);
        }

        return Customer::create(array_merge([
            'branch_id' => $branch->id,
            'business_id' => $branch->business_id,
            'customer_code' => 'CUST' . rand(1000, 9999),
            'name' => 'Test Customer',
            'phone' => '98765432' . rand(10, 99),
            'address' => 'Test Address, Mumbai',
            'customer_type' => 'retail',
            'is_active' => true,
        ], $attributes));
    }

    /**
     * Create a complete product hierarchy (brand -> category -> subcategory -> variant)
     */
    protected function createProduct(array $attributes = []): ProductVariant
    {
        // Use the first available branch to ensure multi-tenancy fields
        $branch = Branch::query()->firstOrFail();
        $businessId = $branch->business_id;

        $brand = Brand::create([
            'name' => 'Test Brand ' . rand(1000, 9999),
            'branch_id' => $branch->id,
            'business_id' => $businessId,
        ]);

        $category = Category::create([
            'name' => 'Test Category ' . rand(1000, 9999),
            'branch_id' => $branch->id,
            'business_id' => $businessId,
        ]);

        // Link brand and category (many-to-many)
        DB::table('brand_categories')->insert([
            'id' => DB::raw('uuid_generate_v7()'),
            'brand_id' => $brand->id,
            'category_id' => $category->id,
            'branch_id' => $branch->id,
            'business_id' => $businessId,
            'created_at' => now(),
        ]);
        
        $subcategory = Subcategory::create([
            'category_id' => $category->id,
            'name' => 'Test Subcategory',
            'branch_id' => $branch->id,
            'business_id' => $businessId,
        ]);
        
        return ProductVariant::create(array_merge([
            'branch_id' => $branch->id,
            'subcategory_id' => $subcategory->id,
            'sku' => 'SKU' . rand(10000, 99999),
            'name' => 'Test Product',
            'packaging_type' => 'Poly Pack',
            'content_quantity' => 1.0,
            'content_unit' => 'L',
            'hsn_code' => '0401',
            'is_active' => true,
            'business_id' => $businessId,
        ], $attributes));
    }

    /**
     * Create a product price
     */
    protected function createPrice(ProductVariant $product, User $user, array $attributes = []): ProductPrice
    {
        $branchId = $product->branch_id;
        $businessId = Branch::query()->find($branchId)?->business_id;
        return ProductPrice::create(array_merge([
            'branch_id' => $branchId,
            'product_variant_id' => $product->id,
            'price_type' => 'retail',
            'price' => 60.00,
            'effective_from' => Carbon::today()->toDateString(),
            'effective_to' => null,
            'status' => 'Active',
            'auto_closed' => false,
            'closed_by' => null,
            'created_by' => $user->id,
            'business_id' => $businessId,
        ], $attributes));
    }

    /**
     * Create a subscription
     */
    protected function createSubscription(Customer $customer, ProductVariant $product, array $attributes = []): Subscription
    {
        $branchId = $customer->branch_id;
        $businessId = Branch::query()->find($branchId)?->business_id;
        // Determine a delivery slot to avoid unique constraint conflicts if not provided
        if (!isset($attributes['delivery_slot'])) {
            $exists = \App\Models\Subscription::where('customer_id', $customer->id)
                ->where('product_variant_id', $product->id)
                ->where('billing_type', $attributes['billing_type'] ?? 'postpaid')
                ->exists();
            $attributes['delivery_slot'] = $exists ? 'evening' : 'morning';
        }

        return Subscription::create(array_merge([
            'branch_id' => $branchId,
            'customer_id' => $customer->id,
            'product_variant_id' => $product->id,
            'package_quantity' => 1,
            'billing_type' => 'postpaid',
            'delivery_schedule_type' => 'custom',
            'price_type' => 'retail',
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
            'excluded_dates' => [],
            'start_date' => Carbon::today()->toDateString(),
            'end_date' => Carbon::today()->addMonth()->toDateString(),
            'auto_renew' => true,
            'is_active' => true,
            'is_paused' => false,
            'business_id' => $businessId,
        ], $attributes));
    }

    /**
     * Create a delivery
     */
    protected function createDelivery(Customer $customer, ProductVariant $product, array $attributes = []): Delivery
    {
        $branchId = $customer->branch_id;
        $businessId = Branch::query()->find($branchId)?->business_id;
        return Delivery::create(array_merge([
            'branch_id' => $branchId,
            'customer_id' => $customer->id,
            'product_variant_id' => $product->id,
            'package_quantity' => 1,
            'unit_price' => 60.00,
            'total_amount' => 60.00,
            'delivery_date' => Carbon::today()->toDateString(),
            'delivery_slot' => 'morning',
            'status' => 'pending',
            'business_id' => $businessId,
        ], $attributes));
    }

    /**
     * Authenticate as user and return token
     */
    protected function actingAsUser(User $user): string
    {
        // Reload user from database without global scopes to ensure we have the correct ID
        $reloadedUser = User::withoutGlobalScopes()->find($user->id);
        if (!$reloadedUser) {
            throw new \Exception('User not found in database');
        }
        
        // Ensure roles are loaded
        $reloadedUser->load('roles');
        
        // Clear ALL tokens from database to avoid Sanctum authentication conflicts
        DB::table('personal_access_tokens')->delete();
        
        $token = $reloadedUser->createToken('test-token')->plainTextToken;
        $this->withHeader('Authorization', 'Bearer ' . $token);
        
        // Also set the auth guard so Auth::id() works for models/observers
        Auth::setUser($reloadedUser);

        // Automatically add business context if user has a business
        if ($reloadedUser->business_id) {
            $this->withHeader('X-Business-Context', $reloadedUser->business_id);
        }

        // Automatically add branch context if user has a branch
        if ($reloadedUser->branch_id) {
            $this->withHeader('X-Branch-Context', $reloadedUser->branch_id);
        }

        return $token;
    }

    /**
     * Create inventory for a product at a branch
     */
    protected function createInventory(Branch $branch, ProductVariant $product, float $quantity = 100.0): void
    {
        // Check if inventory already exists
        $exists = DB::table('inventory')
            ->where('branch_id', $branch->id)
            ->where('product_variant_id', $product->id)
            ->exists();

        if ($exists) {
            // Update existing inventory
            DB::table('inventory')
                ->where('branch_id', $branch->id)
                ->where('product_variant_id', $product->id)
                ->update([
                    'package_count' => (int) $quantity,
                    'last_updated_at' => now(),
                ]);
        } else {
            // Create new inventory
            DB::table('inventory')->insert([
                'id' => DB::raw('uuid_generate_v7()'),
                'branch_id' => $branch->id,
                'product_variant_id' => $product->id,
                'package_count' => (int) $quantity,
                'last_updated_at' => now(),
                'business_id' => $branch->business_id,
            ]);
        }
    }
}
