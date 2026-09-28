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
     * TABLE: product_prices (13 columns)
     * PURPOSE: Immutable price history
     * MULTI-TENANCY: Has business_id and branch_id
     * CRITICAL: Never update, only close and create new
     */
    public function up(): void
    {
        Schema::create('product_prices', function (Blueprint $table) {
            // Primary key
            $table->uuid('id')->primary()->default(DB::raw('uuid_generate_v7()'));
            
            // Multi-tenancy
            $table->uuid('branch_id');
            
            // Product reference
            $table->uuid('product_variant_id');
            
            // Price details
            $table->string('price_type', 255);
            $table->decimal('price', 10, 2);
            $table->date('effective_from');
            $table->date('effective_to')->nullable();
            
            // Status
            $table->string('status', 255)->default('Active');
            $table->boolean('auto_closed')->default(false);
            
            // Closure and creation tracking
            $table->uuid('closed_by')->nullable();
            $table->uuid('created_by');
            
            // Timestamp
            $table->timestamp('created_at')->default(DB::raw('now()'));
            
            // Multi-tenancy
            $table->uuid('business_id');
            
            // Indexes
            $table->index(['product_variant_id', 'price_type', 'effective_from', 'effective_to']);
            $table->index(['product_variant_id', 'effective_from', 'effective_to']);
            $table->index(['price_type', 'effective_from']);
            $table->index(['product_variant_id', 'price_type', 'effective_from']);
            $table->index(['business_id', 'status']);
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('product_prices');
    }
};
