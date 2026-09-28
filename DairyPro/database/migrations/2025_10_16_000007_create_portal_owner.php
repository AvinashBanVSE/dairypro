<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;

return new class extends Migration
{
    /**
     * Run the migrations.
     * 
     * GROUP: User Management
     * PURPOSE: Create portal owner (system administrator)
     * CREDENTIALS: Phone: 7507980750, Password: Avinash@1003
     * 
     * Portal Owner is the super admin who can:
     * - Create and manage businesses
     * - Access all business data
     * - Not tied to any specific business or branch
     */
    public function up(): void
    {
        DB::transaction(function () {
            // Check if portal owner already exists (idempotent)
            $existingPortalOwner = DB::table('users')->where('phone', '7507980750')->first();
            
            if (!$existingPortalOwner) {
                // Generate UUID for portal owner
                $portalOwnerId = DB::selectOne('SELECT uuid_generate_v7() as id')->id;
                
                // Create portal owner user
                DB::table('users')->insert([
                    'id' => $portalOwnerId,
                    'branch_id' => null, // Portal owner is not tied to any branch
                    'business_id' => null, // Portal owner is not tied to any business
                    'name' => 'Avinash Ban',
                    'email' => 'a7507980750@gmail.com',
                    'phone' => '7507980750',
                    'password' => Hash::make('Avinash@1003'),
                    'is_active' => true,
                    'created_at' => now(),
                    'updated_at' => now(),
                ]);

                // Assign portal_owner role
                DB::table('user_roles')->insert([
                    'user_id' => $portalOwnerId,
                    'role' => 'portal_owner',
                    'created_at' => now(),
                ]);
            } else {
                // If user exists but role doesn't, create the role
                $existingRole = DB::table('user_roles')
                    ->where('user_id', $existingPortalOwner->id)
                    ->where('role', 'portal_owner')
                    ->first();
                
                if (!$existingRole) {
                    DB::table('user_roles')->insert([
                        'user_id' => $existingPortalOwner->id,
                        'role' => 'portal_owner',
                        'created_at' => now(),
                    ]);
                }
            }
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        DB::transaction(function () {
            // Get portal owner user
            $portalOwner = DB::table('users')->where('phone', '7507980750')->first();
            
            if ($portalOwner) {
                // Delete user roles
                DB::table('user_roles')
                    ->where('user_id', $portalOwner->id)
                    ->delete();
                
                // Delete user permissions
                DB::table('user_permissions')
                    ->where('user_id', $portalOwner->id)
                    ->delete();
                
                // Delete the user
                DB::table('users')
                    ->where('id', $portalOwner->id)
                    ->delete();
            }
        });
    }
};
