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
     * TABLE: product_variants (14 columns)
     * PURPOSE: Actual products (package-centric model)
     * MULTI-TENANCY: Has business_id and branch_id
     * SOFT DELETE: Yes (deleted_at)
     */
    public function up(): void
    {
        Schema::create('product_variants', function (Blueprint $table) {
            // Primary key
            $table->uuid('id')->primary()->default(DB::raw('uuid_generate_v7()'));
            
            // Multi-tenancy
            $table->uuid('branch_id');
            
            // Product hierarchy
            $table->uuid('subcategory_id');
            
            // Product information
            $table->string('sku', 100);
            $table->string('name', 255);
            $table->string('packaging_type', 255)->nullable();
            $table->decimal('content_quantity', 10, 3);
            $table->string('content_unit', 255);
            $table->string('hsn_code', 20)->nullable();
            
            // Inventory management
            $table->integer('reorder_level')->nullable()->default(10)->comment('Minimum stock level before reorder alert');
            
            // Status
            $table->boolean('is_active')->default(true);
            
            // Timestamps
            $table->timestamp('created_at')->default(DB::raw('now()'));
            $table->timestamp('updated_at')->default(DB::raw('now()'));
            $table->timestamp('deleted_at')->nullable();
            
            // Multi-tenancy
            $table->uuid('business_id');
            
            // Unique constraint
            $table->unique(['branch_id', 'sku', 'deleted_at']);
            
            // Indexes
            $table->index('sku');
            $table->index('branch_id');
            $table->index(['is_active', 'subcategory_id']);
            $table->index(['business_id', 'is_active']);
            $table->index('deleted_at');
            $table->index(['branch_id', 'reorder_level']); // For inventory alerts
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('product_variants');
    }
};
