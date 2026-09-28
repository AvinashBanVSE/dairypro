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
     * TABLE: user_permissions (7 columns)
     * PURPOSE: Granular user permissions
     * MULTI-TENANCY: Permission table (no business_id needed)
     */
    public function up(): void
    {
        Schema::create('user_permissions', function (Blueprint $table) {
            // Primary key
            $table->uuid('id')->primary()->default(DB::raw('uuid_generate_v7()'));
            
            // User reference
            $table->uuid('user_id');
            
            // Permission details
            $table->string('permission', 100);
            $table->string('resource', 100);
            $table->string('action', 50);
            
            // Granted by
            $table->uuid('granted_by')->nullable();
            
            // Timestamp
            $table->timestamp('created_at')->default(DB::raw('now()'));
            
            // Unique constraint (composite)
            $table->unique(['user_id', 'permission', 'resource', 'action'], 'user_permissions_user_id_permission_resource_action_unique');
            
            // Index
            $table->index(['user_id', 'resource']);
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('user_permissions');
    }
};
