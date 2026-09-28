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
     * GROUP: Supplier Management
     * TABLE: purchase_order_items (13 columns)
     * PURPOSE: Line items for purchase orders
     * MULTI-TENANCY: Missing business_id
     */
    public function up(): void
    {
        Schema::create('purchase_order_items', function (Blueprint $table) {
            // Primary key
            $table->uuid('id')->primary()->default(DB::raw('uuid_generate_v7()'));
            
            // Purchase order reference
            $table->uuid('purchase_order_id');
            
            // Product references
            $table->uuid('product_variant_id')->nullable();
            $table->string('raw_material_type', 255)->nullable();
            $table->string('item_description', 255);
            
            // Quantities
            $table->decimal('quantity_ordered', 10, 3);
            $table->decimal('quantity_received', 10, 3)->default(0);
            $table->string('unit', 255);
            
            // Costs
            $table->decimal('unit_cost', 10, 2);
            $table->decimal('total_cost', 15, 2);
            
            // Notes
            $table->text('notes')->nullable();
            
            // Timestamps
            $table->timestamp('created_at')->nullable();
            $table->timestamp('updated_at')->nullable();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('purchase_order_items');
    }
};
