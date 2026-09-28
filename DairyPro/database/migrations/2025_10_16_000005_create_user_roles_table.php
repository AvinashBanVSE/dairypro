<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    /**
     * Run the migrations.
     * 
     * GROUP: User Management
     * TABLE: user_roles (3 columns)
     * PURPOSE: Many-to-many user role assignments
     * MULTI-TENANCY: Junction table (no business_id needed)
     * 
     * Available Roles:
     * - portal_owner
     * - business_owner
     * - manager
     * - accountant
     * - delivery_staff
     * - counter_staff
     */
    public function up(): void
    {
        Schema::create('user_roles', function (Blueprint $table) {
            // User reference
            $table->uuid('user_id');
            
            // Timestamp
            $table->timestamp('created_at')->default(DB::raw('now()'));
            
            // Role name
            $table->text('role')->nullable();
            
            // Index
            $table->index('user_id');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('user_roles');
    }
};
