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
     * GROUP: Multi-Tenancy
     * TABLE: branches (13 columns)
     * PURPOSE: Physical branch locations with GPS coordinates for route optimization
     * MULTI-TENANCY: Has business_id (FK added in separate migration)
     * SOFT DELETE: Yes (deleted_at)
     */
    public function up(): void
    {
        Schema::create('branches', function (Blueprint $table) {
            // Primary key
            $table->uuid('id')->primary()->default(DB::raw('uuid_generate_v7()'));
            
            // Branch information
            $table->string('name', 255);
            $table->string('code', 50);
            $table->text('address')->nullable();
            $table->string('phone', 20)->nullable();
            
            // Location (for map integration and route optimization)
            $table->decimal('latitude', 10, 8)->nullable();
            $table->decimal('longitude', 11, 8)->nullable();
            
            $table->string('timezone', 50)->default('Asia/Kolkata');
            
            // Status
            $table->boolean('is_active')->default(true);
            
            // Timestamps
            $table->timestamp('created_at')->default(DB::raw('now()'));
            $table->timestamp('updated_at')->default(DB::raw('now()'));
            $table->timestamp('deleted_at')->nullable();
            
            // Multi-tenancy (FK added in separate migration)
            $table->uuid('business_id');
            
            // Unique constraint
            $table->unique(['code', 'deleted_at']);
            
            // Indexes
            $table->index(['business_id', 'is_active']);
            $table->index('deleted_at');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('branches');
    }
};
