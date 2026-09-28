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
     * TABLE: users (12 columns)
     * PURPOSE: System users (staff members)
     * MULTI-TENANCY: Has business_id and branch_id (both nullable for portal_owner)
     */
    public function up(): void
    {
        Schema::create('users', function (Blueprint $table) {
            // Primary key
            $table->uuid('id')->primary()->default(DB::raw('uuid_generate_v7()'));
            
            // Multi-tenancy (nullable for portal_owner role)
            $table->uuid('branch_id')->nullable();
            
            // User information
            $table->string('name', 255);
            $table->string('email', 255)->nullable();
            $table->string('phone', 20);
            $table->string('password', 255);
            $table->rememberToken();
            
            // Status
            $table->boolean('is_active')->default(true);
            $table->timestamp('last_login_at')->nullable();
            
            // Timestamps
            $table->timestamp('created_at')->default(DB::raw('now()'));
            $table->timestamp('updated_at')->default(DB::raw('now()'));
            $table->timestamp('deleted_at')->nullable();
            
            // Multi-tenancy (nullable for portal_owner role)
            $table->uuid('business_id')->nullable();
            
            // Unique constraints
            $table->unique('email');
            $table->unique('phone');
            
            // Indexes
            $table->index('branch_id');
            $table->index('deleted_at');
            $table->index(['is_active', 'branch_id']);
            $table->index(['business_id', 'is_active']);
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('users');
    }
};
