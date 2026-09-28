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
     * TABLE: subcategories (6 columns)
     * PURPOSE: Third level of product hierarchy (under categories)
     * MULTI-TENANCY: Has business_id and branch_id
     */
    public function up(): void
    {
        Schema::create('subcategories', function (Blueprint $table) {
            // Primary key
            $table->uuid('id')->primary()->default(DB::raw('uuid_generate_v7()'));
            
            // Multi-tenancy
            $table->uuid('branch_id');
            
            // Subcategory hierarchy
            $table->uuid('category_id');
            
            // Subcategory information
            $table->string('name', 255);
            
            // Timestamp
            $table->timestamp('created_at')->default(DB::raw('now()'));
            
            // Multi-tenancy
            $table->uuid('business_id');
            
            // Unique constraint
            $table->unique(['branch_id', 'category_id', 'name']);
            
            // Indexes
            $table->index('branch_id');
            $table->index('business_id');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('subcategories');
    }
};
