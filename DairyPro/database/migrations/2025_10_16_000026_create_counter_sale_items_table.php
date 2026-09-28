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
     * GROUP: Point of Sale
     * TABLE: counter_sale_items (9 columns)
     * PURPOSE: POS transaction line items
     * MULTI-TENANCY: Has business_id and branch_id
     */
    public function up(): void
    {
        Schema::create('counter_sale_items', function (Blueprint $table) {
            // Primary key
            $table->uuid('id')->primary()->default(DB::raw('uuid_generate_v7()'));
            
            // Multi-tenancy
            $table->uuid('branch_id');
            $table->uuid('business_id');
            
            // References
            $table->uuid('counter_sale_id');
            $table->uuid('product_variant_id');
            
            // Item details
            $table->integer('package_quantity');
            $table->decimal('unit_price', 10, 2);
            $table->decimal('total_amount', 10, 2);
            
            // Timestamp
            $table->timestamp('created_at')->default(DB::raw('now()'));
            
            // Indexes
            $table->index(['business_id', 'counter_sale_id']);
            $table->index('business_id');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('counter_sale_items');
    }
};
