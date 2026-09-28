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
     * GROUP: Product Management
     * TABLE: inventory (6 columns)
     * PURPOSE: Current stock levels by branch and product
     * MULTI-TENANCY: Has business_id and branch_id
     */
    public function up(): void
    {
        Schema::create('inventory', function (Blueprint $table) {
            // Primary key
            $table->uuid('id')->primary()->default(DB::raw('uuid_generate_v7()'));
            
            // Multi-tenancy
            $table->uuid('branch_id');
            
            // Product reference
            $table->uuid('product_variant_id');
            
            // Stock level
            $table->integer('package_count')->default(0);
            
            // Timestamp
            $table->timestamp('last_updated_at')->default(DB::raw('now()'));
            
            // Multi-tenancy
            $table->uuid('business_id');
            
            // Unique constraint
            $table->unique(['branch_id', 'product_variant_id']);
            
            // Indexes
            $table->index(['branch_id', 'product_variant_id', 'package_count']);
            $table->index(['package_count', 'branch_id']);
            $table->index('business_id');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('inventory');
    }
};
