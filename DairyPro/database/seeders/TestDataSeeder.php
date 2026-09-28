<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use App\Models\Business;
use App\Models\Branch;
use App\Models\User;
use App\Models\UserRole;
use App\Models\Brand;
use App\Models\Category;
use App\Models\Subcategory;
use App\Models\ProductVariant;
use App\Models\Customer;
use App\Models\Subscription;
use App\Models\Delivery;
use App\Models\Invoice;
use App\Models\Payment;
use App\Models\Inventory;
use Carbon\Carbon;

class TestDataSeeder extends Seeder
{
    /**
     * Run the database seeds for Mode Visibility Testing
     */
    public function run(): void
    {
        $this->command->info('🌱 Starting Test Data Seeding...');
        
        // Password hash for all test users: "password"
        $passwordHash = Hash::make('password');
        
        // ========================================
        // 1. BUSINESSES
        // ========================================
        $this->command->info('📊 Creating businesses...');
        
        $businessA = Business::create([
            'id' => 'b1111111-1111-1111-1111-111111111111',
            'business_name' => 'Dairy Fresh Pvt Ltd',
            'business_code' => 'DFRESH',
            'contact_person' => 'Mr. Sharma',
            'email' => 'contact@dairyfresh.com',
            'phone' => '9999900011',
            'address' => 'New Delhi, India',
            'is_active' => true,
        ]);
        
        $businessB = Business::create([
            'id' => 'b2222222-2222-2222-2222-222222222222',
            'business_name' => 'Milk Masters Co',
            'business_code' => 'MMASTERS',
            'contact_person' => 'Mr. Patel',
            'email' => 'info@milkmasters.com',
            'phone' => '9999900022',
            'address' => 'Mumbai, India',
            'is_active' => true,
        ]);
        
        $this->command->info('✅ Created 2 businesses');
        
        // ========================================
        // 2. BRANCHES
        // ========================================
        $this->command->info('🏪 Creating branches...');
        
        $branchA1 = Branch::create([
            'id' => 'a1111111-1111-1111-1111-111111111111',
            'business_id' => $businessA->id,
            'name' => 'North Delhi Branch',
            'code' => 'DF-NORTH',
            'phone' => '9999900101',
            'address' => 'North Delhi, India',
            'is_active' => true,
        ]);
        
        $branchA2 = Branch::create([
            'id' => 'a2222222-2222-2222-2222-222222222222',
            'business_id' => $businessA->id,
            'name' => 'South Delhi Branch',
            'code' => 'DF-SOUTH',
            'phone' => '9999900102',
            'address' => 'South Delhi, India',
            'is_active' => true,
        ]);
        
        $branchB1 = Branch::create([
            'id' => 'b1111111-1111-1111-1111-111111111112',
            'business_id' => $businessB->id,
            'name' => 'East Mumbai Branch',
            'code' => 'MM-EAST',
            'phone' => '9999900201',
            'address' => 'East Mumbai, India',
            'is_active' => true,
        ]);
        
        $branchB2 = Branch::create([
            'id' => 'b2222222-2222-2222-2222-222222222223',
            'business_id' => $businessB->id,
            'name' => 'West Mumbai Branch',
            'code' => 'MM-WEST',
            'phone' => '9999900202',
            'address' => 'West Mumbai, India',
            'is_active' => true,
        ]);
        
        $this->command->info('✅ Created 4 branches');
        
        // ========================================
        // 3. USERS (Skip portal owner - already created by migration)
        // ========================================
        $this->command->info('👥 Creating users...');
        
        // Update existing portal owner phone
        $portalOwner = User::where('email', 'portal@dairypro.com')->first();
        if ($portalOwner) {
            $portalOwner->update([
                'phone' => '9999900001',
                'password' => $passwordHash
            ]);
            $this->command->info('✅ Updated existing portal owner');
        }
        
        // Business A Users
        $businessOwnerA = User::create([
            'id' => 'a1111111-1111-1111-1111-111111111101',
            'name' => 'Priya Sharma (Business Owner A)',
            'phone' => '9999900002',
            'password' => $passwordHash,
            'email' => 'priya@dairyfresh.com',
            'business_id' => $businessA->id,
            'branch_id' => $branchA1->id,
            'is_active' => true,
        ]);
        
        $managerA1 = User::create([
            'id' => 'a1111111-1111-1111-1111-111111111102',
            'name' => 'Suresh Reddy (Manager A1)',
            'phone' => '9999900004',
            'password' => $passwordHash,
            'email' => 'suresh@dairyfresh.com',
            'business_id' => $businessA->id,
            'branch_id' => $branchA1->id,
            'is_active' => true,
        ]);
        
        $accountantA1 = User::create([
            'id' => 'a1111111-1111-1111-1111-111111111103',
            'name' => 'Kavita Singh (Accountant A1)',
            'phone' => '9999900005',
            'password' => $passwordHash,
            'email' => 'kavita@dairyfresh.com',
            'business_id' => $businessA->id,
            'branch_id' => $branchA1->id,
            'is_active' => true,
        ]);
        
        $deliveryStaffA1 = User::create([
            'id' => 'a1111111-1111-1111-1111-111111111104',
            'name' => 'Vijay Kumar (Delivery Staff A1)',
            'phone' => '9999900006',
            'password' => $passwordHash,
            'email' => 'vijay@dairyfresh.com',
            'business_id' => $businessA->id,
            'branch_id' => $branchA1->id,
            'is_active' => true,
        ]);
        
        // Business B Users
        $businessOwnerB = User::create([
            'id' => 'c2222222-2222-2222-2222-222222222201',
            'name' => 'Amit Patel (Business Owner B)',
            'phone' => '9999900003',
            'password' => $passwordHash,
            'email' => 'amit@milkmasters.com',
            'business_id' => $businessB->id,
            'branch_id' => $branchB1->id,
            'is_active' => true,
        ]);
        
        $managerB1 = User::create([
            'id' => 'c2222222-2222-2222-2222-222222222202',
            'name' => 'Meera Desai (Manager B1)',
            'phone' => '9999900007',
            'password' => $passwordHash,
            'email' => 'meera@milkmasters.com',
            'business_id' => $businessB->id,
            'branch_id' => $branchB1->id,
            'is_active' => true,
        ]);
        
        $this->command->info('✅ Created 6 users');
        
        // ========================================
        // 4. USER ROLES
        // ========================================
        $this->command->info('🔐 Assigning roles...');
        
        // Assign roles
        UserRole::create(['user_id' => $businessOwnerA->id, 'role' => 'business_owner']);
        UserRole::create(['user_id' => $businessOwnerB->id, 'role' => 'business_owner']);
        UserRole::create(['user_id' => $managerA1->id, 'role' => 'manager']);
        UserRole::create(['user_id' => $managerB1->id, 'role' => 'manager']);
        UserRole::create(['user_id' => $accountantA1->id, 'role' => 'accountant']);
        UserRole::create(['user_id' => $deliveryStaffA1->id, 'role' => 'delivery_staff']);
        
        $this->command->info('✅ Assigned 6 roles');
        
        // ========================================
        // 5. PRODUCT TAXONOMY
        // ========================================
        $this->command->info('🏷️  Creating product taxonomy...');
        
        // Brands
        $brandAmul = Brand::create([
            'name' => 'Amul',
            'business_id' => $businessA->id,
            'branch_id' => $branchA1->id,
        ]);
        
        $brandMotherDairy = Brand::create([
            'name' => 'Mother Dairy',
            'business_id' => $businessB->id,
            'branch_id' => $branchB1->id,
        ]);
        
        // Categories
        $catDairy = Category::create([
            'name' => 'Dairy Products',
            'business_id' => $businessA->id,
            'branch_id' => $branchA1->id,
        ]);
        
        // Subcategories
        $subMilk = Subcategory::create([
            'category_id' => $catDairy->id,
            'name' => 'Milk',
            'business_id' => $businessA->id,
            'branch_id' => $branchA1->id,
        ]);
        
        $subYogurt = Subcategory::create([
            'category_id' => $catDairy->id,
            'name' => 'Yogurt',
            'business_id' => $businessA->id,
            'branch_id' => $branchA1->id,
        ]);
        
        // Associate brands with categories
        DB::table('brand_categories')->insert([
            ['brand_id' => $brandAmul->id, 'category_id' => $catDairy->id, 'business_id' => $businessA->id, 'branch_id' => $branchA1->id, 'created_at' => now()],
            ['brand_id' => $brandMotherDairy->id, 'category_id' => $catDairy->id, 'business_id' => $businessB->id, 'branch_id' => $branchB1->id, 'created_at' => now()],
        ]);
        
        $this->command->info('✅ Created product taxonomy');
        
        // ========================================
        // 6. PRODUCT VARIANTS
        // ========================================
        $this->command->info('📦 Creating product variants...');
        
        // Business A Products
        $productA1 = ProductVariant::create([
            'business_id' => $businessA->id,
            'branch_id' => $branchA1->id,
            'subcategory_id' => $subMilk->id,
            'sku' => 'AMUL-MILK-500',
            'name' => 'Amul Full Cream Milk 500ml',
            'packaging_type' => 'Pouch',
            'content_unit' => 'milliliter',
            'content_quantity' => 500,
            'hsn_code' => '0401',
            'is_active' => true,
        ]);
        
        $productA2 = ProductVariant::create([
            'business_id' => $businessA->id,
            'branch_id' => $branchA1->id,
            'subcategory_id' => $subMilk->id,
            'sku' => 'AMUL-MILK-1L',
            'name' => 'Amul Full Cream Milk 1 Liter',
            'packaging_type' => 'Bottle',
            'content_unit' => 'liter',
            'content_quantity' => 1,
            'hsn_code' => '0401',
            'is_active' => true,
        ]);
        
        // Business B Products
        $productB1 = ProductVariant::create([
            'business_id' => $businessB->id,
            'branch_id' => $branchB1->id,
            'subcategory_id' => $subMilk->id,
            'sku' => 'MD-MILK-500',
            'name' => 'Mother Dairy Toned Milk 500ml',
            'packaging_type' => 'Tetra Pack',
            'content_unit' => 'milliliter',
            'content_quantity' => 500,
            'hsn_code' => '0401',
            'is_active' => true,
        ]);
        
        // Set prices
        DB::table('product_prices')->insert([
            ['product_variant_id' => $productA1->id, 'price_type' => 'retail', 'price' => 25.00, 'effective_from' => Carbon::now()->subDays(30), 'business_id' => $businessA->id, 'branch_id' => $branchA1->id, 'created_by' => $businessOwnerA->id, 'created_at' => now()],
            ['product_variant_id' => $productA1->id, 'price_type' => 'wholesale', 'price' => 22.00, 'effective_from' => Carbon::now()->subDays(30), 'business_id' => $businessA->id, 'branch_id' => $branchA1->id, 'created_by' => $businessOwnerA->id, 'created_at' => now()],
            ['product_variant_id' => $productA2->id, 'price_type' => 'retail', 'price' => 48.00, 'effective_from' => Carbon::now()->subDays(30), 'business_id' => $businessA->id, 'branch_id' => $branchA1->id, 'created_by' => $businessOwnerA->id, 'created_at' => now()],
            ['product_variant_id' => $productA2->id, 'price_type' => 'wholesale', 'price' => 45.00, 'effective_from' => Carbon::now()->subDays(30), 'business_id' => $businessA->id, 'branch_id' => $branchA1->id, 'created_by' => $businessOwnerA->id, 'created_at' => now()],
            ['product_variant_id' => $productB1->id, 'price_type' => 'retail', 'price' => 24.00, 'effective_from' => Carbon::now()->subDays(30), 'business_id' => $businessB->id, 'branch_id' => $branchB1->id, 'created_by' => $businessOwnerB->id, 'created_at' => now()],
            ['product_variant_id' => $productB1->id, 'price_type' => 'wholesale', 'price' => 21.00, 'effective_from' => Carbon::now()->subDays(30), 'business_id' => $businessB->id, 'branch_id' => $branchB1->id, 'created_by' => $businessOwnerB->id, 'created_at' => now()],
        ]);
        
        $this->command->info('✅ Created 3 product variants with prices');
        
        // ========================================
        // 7. INVENTORY
        // ========================================
        $this->command->info('📊 Creating inventory records...');
        
        Inventory::create([
            'business_id' => $businessA->id,
            'branch_id' => $branchA1->id,
            'product_variant_id' => $productA1->id,
            'package_count' => 100,
        ]);
        
        Inventory::create([
            'business_id' => $businessA->id,
            'branch_id' => $branchA1->id,
            'product_variant_id' => $productA2->id,
            'package_count' => 50,
        ]);
        
        Inventory::create([
            'business_id' => $businessB->id,
            'branch_id' => $branchB1->id,
            'product_variant_id' => $productB1->id,
            'package_count' => 75,
        ]);
        
        $this->command->info('✅ Created 3 inventory records');
        
        // ========================================
        // 8. CUSTOMERS
        // ========================================
        $this->command->info('👤 Creating customers...');
        
        Customer::withoutEvents(function () use (
            $businessA, $branchA1, $businessB, $branchB1,
            &$customerA1, &$customerA2, &$customerB1
        ) {
            $customerA1 = Customer::create([
                'business_id' => $businessA->id,
                'branch_id' => $branchA1->id,
                'customer_code' => 'CUST-A-0001',
                'name' => 'Ramesh Gupta',
                'phone' => '9999800001',
                'customer_type' => 'retail',
                'address' => 'A-123, Sector 10, North Delhi',
                'is_active' => true,
            ]);
            
            $customerA2 = Customer::create([
                'business_id' => $businessA->id,
                'branch_id' => $branchA1->id,
                'customer_code' => 'CUST-A-0002',
                'name' => 'Sunita Verma',
                'phone' => '9999800002',
                'customer_type' => 'retail',
                'address' => 'B-456, Sector 15, North Delhi',
                'is_active' => true,
            ]);
            
            $customerB1 = Customer::create([
                'business_id' => $businessB->id,
                'branch_id' => $branchB1->id,
                'customer_code' => 'CUST-B-0001',
                'name' => 'Rajesh Shah',
                'phone' => '9999800003',
                'customer_type' => 'wholesale',
                'address' => 'Shop 12, East Mumbai Market',
                'is_active' => true,
            ]);
        });
        
        $this->command->info('✅ Created 3 customers');
        
        // ========================================
        // 9. SUBSCRIPTIONS
        // ========================================
        $this->command->info('🔄 Creating subscriptions...');
        
        $subscriptionA1 = Subscription::create([
            'business_id' => $businessA->id,
            'branch_id' => $branchA1->id,
            'customer_id' => $customerA1->id,
            'product_variant_id' => $productA1->id,
            'package_quantity' => 2,
            'billing_type' => 'monthly',
            'delivery_schedule_type' => 'custom',
            'price_type' => 'retail',
            'delivery_slot' => 'morning',
            'delivery_days' => ['mon','tue','wed','thu','fri','sat'],
            'excluded_dates' => [],
            'start_date' => Carbon::now()->subDays(30),
            'auto_renew' => true,
            'is_active' => true,
            'is_paused' => false,
        ]);
        
        $subscriptionA2 = Subscription::create([
            'business_id' => $businessA->id,
            'branch_id' => $branchA1->id,
            'customer_id' => $customerA2->id,
            'product_variant_id' => $productA2->id,
            'package_quantity' => 1,
            'billing_type' => 'monthly',
            'delivery_schedule_type' => 'custom',
            'price_type' => 'retail',
            'delivery_slot' => 'evening',
            'delivery_days' => ['mon','wed','fri'],
            'excluded_dates' => [],
            'start_date' => Carbon::now()->subDays(20),
            'auto_renew' => true,
            'is_active' => true,
            'is_paused' => false,
        ]);
        
        $this->command->info('✅ Created 2 subscriptions');
        
        // ========================================
        // 10. DELIVERIES
        // ========================================
        $this->command->info('🚚 Creating deliveries...');
        
        // Today's deliveries
        Delivery::create([
            'business_id' => $businessA->id,
            'branch_id' => $branchA1->id,
            'subscription_id' => $subscriptionA1->id,
            'customer_id' => $customerA1->id,
            'product_variant_id' => $productA1->id,
            'delivery_date' => Carbon::today(),
            'delivery_slot' => 'morning',
            'package_quantity' => 2,
            'unit_price' => 25.00,
            'total_amount' => 50.00,
            'status' => 'pending',
        ]);
        
        Delivery::create([
            'business_id' => $businessA->id,
            'branch_id' => $branchA1->id,
            'subscription_id' => $subscriptionA2->id,
            'customer_id' => $customerA2->id,
            'product_variant_id' => $productA2->id,
            'delivery_date' => Carbon::today(),
            'delivery_slot' => 'evening',
            'package_quantity' => 1,
            'unit_price' => 48.00,
            'total_amount' => 48.00,
            'status' => 'assigned',
            'assigned_to' => $deliveryStaffA1->id,
        ]);
        
        // Yesterday's completed deliveries
        Delivery::create([
            'business_id' => $businessA->id,
            'branch_id' => $branchA1->id,
            'subscription_id' => $subscriptionA1->id,
            'customer_id' => $customerA1->id,
            'product_variant_id' => $productA1->id,
            'delivery_date' => Carbon::yesterday(),
            'delivery_slot' => 'morning',
            'package_quantity' => 2,
            'delivered_package_count' => 2,
            'unit_price' => 25.00,
            'total_amount' => 50.00,
            'status' => 'delivered',
            'assigned_to' => $deliveryStaffA1->id,
        ]);
        
        $this->command->info('✅ Created 3 deliveries');
        
        // ========================================
        // 11. INVOICES
        // ========================================
        $this->command->info('💰 Creating invoices...');
        
        $invoiceA1 = Invoice::create([
            'business_id' => $businessA->id,
            'branch_id' => $branchA1->id,
            'customer_id' => $customerA1->id,
            'invoice_number' => 'INV-2024-001',
            'invoice_month' => Carbon::now()->format('Y-m'),
            'billing_period_start' => Carbon::now()->startOfMonth(),
            'billing_period_end' => Carbon::now()->endOfMonth(),
            'total_amount' => 1500.00,
            'paid_amount' => 500.00,
            'balance' => 1000.00,
            'status' => 'issued',
            'issued_at' => Carbon::now()->startOfMonth(),
            'due_date' => Carbon::now()->startOfMonth()->addDays(15),
        ]);
        
        $this->command->info('✅ Created 1 invoice');
        
        // ========================================
        // 12. PAYMENTS
        // ========================================
        $this->command->info('💳 Creating payments...');
        
        Payment::create([
            'business_id' => $businessA->id,
            'branch_id' => $branchA1->id,
            'customer_id' => $customerA1->id,
            'amount' => 500.00,
            'payment_method' => 'cash',
            'payment_date' => Carbon::now(),
            'reference_number' => 'RCPT-500-001',
            'notes' => 'Seed payment',
            'recorded_by' => $businessOwnerA->id,
        ]);
        
        $this->command->info('✅ Created 1 payment');
        
        // ========================================
        // SUMMARY
        // ========================================
        $this->command->info('');
        $this->command->info('🎉 ===== TEST DATA SEEDING COMPLETE ===== 🎉');
        $this->command->info('');
        $this->command->info('📊 Summary:');
        $this->command->info('  • 2 Businesses');
        $this->command->info('  • 4 Branches');
        $this->command->info('  • 7 Users (1 portal owner + 2 business owners + 2 managers + 1 accountant + 1 delivery staff)');
        $this->command->info('  • 2 Brands, 1 Category, 2 Subcategories');
        $this->command->info('  • 3 Product Variants');
        $this->command->info('  • 3 Inventory Records');
        $this->command->info('  • 3 Customers');
        $this->command->info('  • 2 Subscriptions');
        $this->command->info('  • 3 Deliveries');
        $this->command->info('  • 1 Invoice');
        $this->command->info('  • 1 Payment');
        $this->command->info('');
        $this->command->info('🔑 Test User Credentials (all passwords: "password"):');
        $this->command->info('  • Portal Owner: 9999900001');
        $this->command->info('  • Business Owner A: 9999900002');
        $this->command->info('  • Business Owner B: 9999900003');
        $this->command->info('  • Manager A: 9999900004');
        $this->command->info('  • Accountant A: 9999900005');
        $this->command->info('  • Delivery Staff A: 9999900006');
        $this->command->info('  • Manager B: 9999900007');
        $this->command->info('');
    }
}
