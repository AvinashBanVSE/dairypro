<?php

namespace Database\Seeders;

use App\Models\User;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\DB;

class DatabaseSeeder extends Seeder
{
    /**
     * Seed the application's database.
     * 
     * NOTE: No seeding is required for initial setup.
     * All initial data (including portal owner) is created through migrations.
     */
    public function run(): void
    {
        // Portal Owner is created in: 2025_10_16_000007_create_portal_owner.php
        // Credentials: Phone: 7507980750, Password: Avinash@1003
        
        // This seeder is kept empty intentionally.
        // Add custom seed data here only if needed for development/testing.
    }
}
