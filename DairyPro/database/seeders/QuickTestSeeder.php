<?php

declare(strict_types=1);

namespace Database\Seeders;

use Carbon\Carbon;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;

class QuickTestSeeder extends Seeder
{
    public function run(): void
    {
        $this->command->info('=== QuickTestSeeder: seeding test data ===');
        DB::beginTransaction();
        try {
            $password = Hash::make('password');

            // 1) Update existing portal owner
            $portalOwner = DB::table('users')
                ->whereExists(function ($q) {
                    $q->select(DB::raw(1))
                        ->from('user_roles')
                        ->whereRaw('user_roles.user_id = users.id')
                        ->where('user_roles.role', 'portal_owner');
                })->first();
            if ($portalOwner) {
                DB::table('users')->where('id', $portalOwner->id)->update([
                    'phone' => '9999900001',
                    'password' => $password,
                    'name' => 'Portal Owner (Test)',
                    'updated_at' => now(),
                ]);
            }

            // 2) One Business + Two Branches
            $bizA = DB::table('businesses')->insertGetId([
                'id' => DB::raw('uuid_generate_v7()'),
                'business_name' => 'Test Dairy Co',
                'business_code' => 'TEST-DAIRY',
                'contact_person' => 'Owner A',
                'email' => 'owner@testdairy.com',
                'phone' => '9999901000',
                'address' => '1 Dairy Lane, City',
                'business_type' => 'dairy',
                'subscription_plan' => 'premium',
                'subscription_status' => 'active',
                'is_active' => true,
                'created_at' => now(), 'updated_at' => now(),
            ], 'id');

            $branchA1 = DB::table('branches')->insertGetId([
                'id' => DB::raw('uuid_generate_v7()'),
                'business_id' => $bizA,
                'name' => 'Main Branch',
                'code' => 'TEST-MAIN',
                'phone' => '9999901001',
                'address' => 'Main Road, City',
                'timezone' => 'Asia/Kolkata',
                'is_active' => true,
                'created_at' => now(), 'updated_at' => now(),
            ], 'id');
            $branchA2 = DB::table('branches')->insertGetId([
                'id' => DB::raw('uuid_generate_v7()'),
                'business_id' => $bizA,
                'name' => 'East Branch',
                'code' => 'TEST-EAST',
                'phone' => '9999901002',
                'address' => 'East Road, City',
                'timezone' => 'Asia/Kolkata',
                'is_active' => true,
                'created_at' => now(), 'updated_at' => now(),
            ], 'id');

            // 3) Users (business owner + manager)
            $userAO = DB::table('users')->insertGetId([
                'id' => DB::raw('uuid_generate_v7()'),
                'name' => 'Business Owner A',
                'phone' => '9999900002',
                'password' => $password,
                'email' => 'ownerA@testdairy.com',
                'business_id' => $bizA,
                'branch_id' => $branchA1,
                'is_active' => true,
                'created_at' => now(), 'updated_at' => now(),
            ], 'id');
            DB::table('user_roles')->insert([
                'user_id' => $userAO,
                'role' => 'business_owner',
                'created_at' => now(),
            ]);
            $userAM = DB::table('users')->insertGetId([
                'id' => DB::raw('uuid_generate_v7()'),
                'name' => 'Manager A1',
                'phone' => '9999900003',
                'password' => $password,
                'email' => 'managerA1@testdairy.com',
                'business_id' => $bizA,
                'branch_id' => $branchA1,
                'is_active' => true,
                'created_at' => now(), 'updated_at' => now(),
            ], 'id');
            DB::table('user_roles')->insert([
                'user_id' => $userAM,
                'role' => 'manager',
                'created_at' => now(),
            ]);

            // 4) Taxonomy + Products
            $brand = DB::table('brands')->insertGetId([
                'id' => DB::raw('uuid_generate_v7()'),
                'name' => 'Amul',
                'business_id' => $bizA,
                'branch_id' => $branchA1,
                'created_at' => now(),
            ], 'id');
            $cat = DB::table('categories')->insertGetId([
                'id' => DB::raw('uuid_generate_v7()'),
                'name' => 'Dairy Products',
                'business_id' => $bizA,
                'branch_id' => $branchA1,
                'created_at' => now(),
            ], 'id');
            $subMilk = DB::table('subcategories')->insertGetId([
                'id' => DB::raw('uuid_generate_v7()'),
                'category_id' => $cat,
                'name' => 'Milk',
                'business_id' => $bizA,
                'branch_id' => $branchA1,
                'created_at' => now(),
            ], 'id');
            DB::table('brand_categories')->insert([
                'brand_id' => $brand,
                'category_id' => $cat,
                'business_id' => $bizA,
                'branch_id' => $branchA1,
                'created_at' => now(),
            ]);

            $p1 = DB::table('product_variants')->insertGetId([
                'id' => DB::raw('uuid_generate_v7()'),
                'branch_id' => $branchA1,
                'subcategory_id' => $subMilk,
                'sku' => 'MILK-1L',
                'name' => 'Full Cream Milk 1L',
                'packaging_type' => 'Poly Pack',
                'content_quantity' => 1.0,
                'content_unit' => 'L',
                'hsn_code' => '0401',
                'is_active' => true,
                'business_id' => $bizA,
                'created_at' => now(), 'updated_at' => now(),
            ], 'id');
            $p2 = DB::table('product_variants')->insertGetId([
                'id' => DB::raw('uuid_generate_v7()'),
                'branch_id' => $branchA1,
                'subcategory_id' => $subMilk,
                'sku' => 'MILK-500ML',
                'name' => 'Toned Milk 500ml',
                'packaging_type' => 'Poly Pack',
                'content_quantity' => 0.5,
                'content_unit' => 'L',
                'hsn_code' => '0401',
                'is_active' => true,
                'business_id' => $bizA,
                'created_at' => now(), 'updated_at' => now(),
            ], 'id');

            foreach ([$p1, $p2] as $pid) {
                DB::table('product_prices')->insert([
                    'id' => DB::raw('uuid_generate_v7()'),
                    'branch_id' => $branchA1,
                    'product_variant_id' => $pid,
                    'price_type' => 'retail',
                    'price' => 50.00,
                    'effective_from' => Carbon::now()->subMonths(1)->format('Y-m-d'),
                    'effective_to' => null,
                    'status' => 'Active',
                    'auto_closed' => false,
                    'closed_by' => null,
                    'created_by' => $userAO,
                    'created_at' => now(),
                    'business_id' => $bizA,
                ]);
                DB::table('product_prices')->insert([
                    'id' => DB::raw('uuid_generate_v7()'),
                    'branch_id' => $branchA1,
                    'product_variant_id' => $pid,
                    'price_type' => 'wholesale',
                    'price' => 45.00,
                    'effective_from' => Carbon::now()->subMonths(1)->format('Y-m-d'),
                    'effective_to' => null,
                    'status' => 'Active',
                    'auto_closed' => false,
                    'closed_by' => null,
                    'created_by' => $userAO,
                    'created_at' => now(),
                    'business_id' => $bizA,
                ]);
            }

            // 5) Customers
            $customers = [];
            for ($i = 1; $i <= 8; $i++) {
                $customers[] = DB::table('customers')->insertGetId([
                    'id' => DB::raw('uuid_generate_v7()'),
                    'branch_id' => $branchA1,
                    'customer_code' => 'CUST-'.str_pad($i, 5, '0', STR_PAD_LEFT),
                    'name' => 'Customer '.$i,
                    'phone' => '99998'.str_pad($i, 5, '0', STR_PAD_LEFT),
                    'alternate_phone' => null,
                    'address' => 'Address '.$i,
                    'customer_type' => $i % 3 === 0 ? 'wholesale' : 'retail',
                    'current_balance' => 0,
                    'is_active' => true,
                    'join_date' => Carbon::now()->subDays(rand(10, 120))->format('Y-m-d'),
                    'business_id' => $bizA,
                    'created_at' => now(), 'updated_at' => now(),
                ], 'id');
            }

            // 6) Inventory
            foreach ([$p1, $p2] as $pid) {
                DB::table('inventory')->insert([
                    'id' => DB::raw('uuid_generate_v7()'),
                    'branch_id' => $branchA1,
                    'product_variant_id' => $pid,
                    'package_count' => rand(50, 150),
                    'last_updated_at' => now(),
                    'business_id' => $bizA,
                ]);
            }

            // 7) Subscriptions & Deliveries
            $subs = [];
            for ($i = 0; $i < 3; $i++) {
                $subs[] = DB::table('subscriptions')->insertGetId([
                    'id' => DB::raw('uuid_generate_v7()'),
                    'branch_id' => $branchA1,
                    'customer_id' => $customers[$i],
                    'product_variant_id' => [$p1, $p2][$i % 2],
                    'package_quantity' => [1, 2, 3][array_rand([0, 1, 2])],
                    'billing_type' => 'monthly',
                    'delivery_schedule_type' => 'custom',
                    'price_type' => 'retail',
                    'delivery_slot' => 'morning',
                    'delivery_days' => json_encode(['mon', 'wed', 'fri']),
                    'excluded_dates' => json_encode([]),
                    'start_date' => Carbon::now()->subDays(15)->format('Y-m-d'),
                    'end_date' => null,
                    'auto_renew' => true,
                    'is_active' => true,
                    'is_paused' => false,
                    'pause_start_date' => null,
                    'pause_end_date' => null,
                    'delivery_base_type' => null,
                    'interval_days' => null,
                    'last_delivery_date' => null,
                    'next_delivery_date' => null,
                    'business_id' => $bizA,
                    'created_at' => now(), 'updated_at' => now(),
                ], 'id');
            }

            $getRetailPrice = function ($productId) use ($branchA1) {
                $row = DB::table('product_prices')
                    ->where('product_variant_id', $productId)
                    ->where('branch_id', $branchA1)
                    ->where('price_type', 'retail')
                    ->orderByDesc('effective_from')
                    ->first();

                return $row?->price ?? 50.00;
            };

            $statuses = ['pending', 'assigned', 'in_transit', 'delivered', 'failed', 'cancelled'];
            for ($i = 0; $i < 12; $i++) {
                $prodId = [$p1, $p2][$i % 2];
                $custId = $customers[$i % count($customers)];
                $qty = [1, 2, 3][array_rand([0, 1, 2])];
                $unitPrice = $getRetailPrice($prodId);
                $status = $statuses[$i % count($statuses)];
                DB::table('deliveries')->insert([
                    'id' => DB::raw('uuid_generate_v7()'),
                    'branch_id' => $branchA1,
                    'delivery_group_id' => null,
                    'subscription_id' => $i < count($subs) ? $subs[$i] : null,
                    'customer_id' => $custId,
                    'product_variant_id' => $prodId,
                    'package_quantity' => $qty,
                    'delivered_package_count' => in_array($status, ['delivered']) ? $qty : null,
                    'unit_price' => $unitPrice,
                    'total_amount' => round($unitPrice * $qty, 2),
                    'delivery_date' => Carbon::now()->subDays(rand(0, 7))->format('Y-m-d'),
                    'delivery_slot' => rand(0, 1) ? 'morning' : 'evening',
                    'assigned_to' => null,
                    'assigned_at' => null,
                    'status' => $status,
                    'completed_at' => $status === 'delivered' ? now() : null,
                    'gps_latitude' => null,
                    'gps_longitude' => null,
                    'gps_captured' => false,
                    'delivery_note' => null,
                    'discount_amount' => 0,
                    'business_id' => $bizA,
                    'created_at' => now(), 'updated_at' => now(),
                ]);
            }

            DB::commit();
            $this->command->info('=== QuickTestSeeder: DONE ===');
        } catch (\Throwable $e) {
            DB::rollBack();
            $this->command->error('Seeder failed: '.$e->getMessage());
            throw $e;
        }
    }
}
