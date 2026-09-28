<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Hash;
use App\Models\Business;
use App\Models\Branch;
use App\Models\User;
use App\Models\UserRole;

class MinimalTestSeeder extends Seeder
{
    /**
     * Run minimal test data for API testing
     */
    public function run(): void
    {
        $this->command->info('🌱 Minimal Test Data Seeding...');
        
        $passwordHash = Hash::make('password');
        
        // Create Business
        $businessA = Business::create([
            'business_name' => 'Test Dairy Co',
            'business_code' => 'TESTDAIRY',
            'phone' => '9999900011',
            'is_active' => true,
        ]);
        
        $this->command->info('✅ Created business');
        
        // Create Branch
        $branchA1 = Branch::create([
            'business_id' => $businessA->id,
            'name' => 'Main Branch',
            'code' => 'MAIN',
            'phone' => '9999900101',
            'is_active' => true,
        ]);
        
        $this->command->info('✅ Created branch');
        
        // Update portal owner
        $portalOwner = User::whereHas('roles', function($q) {
            $q->where('role', 'portal_owner');
        })->first();
        
        if ($portalOwner) {
            $portalOwner->update([
                'phone' => '9999900001',
                'password' => $passwordHash,
                'name' => 'Portal Owner (Test)'
            ]);
            $this->command->info("✅ Updated portal owner: {$portalOwner->email}");
        }
        
        // Create Business Owner
        $businessOwner = User::create([
            'name' => 'Business Owner',
            'phone' => '9999900002',
            'password' => $passwordHash,
            'email' => 'owner@testdairy.com',
            'business_id' => $businessA->id,
            'branch_id' => $branchA1->id,
            'is_active' => true,
        ]);
        
        UserRole::create(['user_id' => $businessOwner->id, 'role' => 'business_owner']);
        
        // Create Manager
        $manager = User::create([
            'name' => 'Branch Manager',
            'phone' => '9999900003',
            'password' => $passwordHash,
            'email' => 'manager@testdairy.com',
            'business_id' => $businessA->id,
            'branch_id' => $branchA1->id,
            'is_active' => true,
        ]);
        
        UserRole::create(['user_id' => $manager->id, 'role' => 'manager']);
        
        $this->command->info('✅ Created users');
        
        $this->command->info('');
        $this->command->info('🎉 ===== MINIMAL TEST DATA COMPLETE ===== 🎉');
        $this->command->info('');
        $this->command->info('🔑 Test Credentials (password: "password"):');
        $this->command->info('  • Portal Owner: 9999900001');
        $this->command->info('  • Business Owner: 9999900002');
        $this->command->info('  • Manager: 9999900003');
        $this->command->info('');
    }
}
