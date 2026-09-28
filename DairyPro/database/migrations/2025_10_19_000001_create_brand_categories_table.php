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
     * TABLE: brand_categories (6 columns)
     * PURPOSE: Junction table for many-to-many relationship between brands and categories
     * MULTI-TENANCY: Has business_id and branch_id for isolation
     */
    public function up(): void
    {
        Schema::create('brand_categories', function (Blueprint $table) {
            // Primary key
            $table->uuid('id')->primary()->default(DB::raw('uuid_generate_v7()'));
            
            // Foreign keys
            $table->uuid('brand_id');
            $table->uuid('category_id');
            
            // Multi-tenancy (CRITICAL for business/branch isolation)
            $table->uuid('branch_id');
            $table->uuid('business_id');
            
            // Timestamp
            $table->timestamp('created_at')->default(DB::raw('now()'));
            
            // Unique constraint: One brand-category pair per branch
            $table->unique(['brand_id', 'category_id', 'branch_id'], 'brand_cat_branch_unique');
            
            // Indexes for performance
            $table->index('brand_id');
            $table->index('category_id');
            $table->index('branch_id');
            $table->index('business_id');
            $table->index(['brand_id', 'branch_id']);
            $table->index(['category_id', 'branch_id']);
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('brand_categories');
    }
};
