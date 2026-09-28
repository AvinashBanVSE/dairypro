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
     * TABLE: goods_receipt_items (13 columns)
     * PURPOSE: Line items for goods receipts
     * MULTI-TENANCY: Missing business_id
     */
    public function up(): void
    {
        Schema::create('goods_receipt_items', function (Blueprint $table) {
            // Primary key
            $table->uuid('id')->primary()->default(DB::raw('uuid_generate_v7()'));
            
            // Goods receipt reference
            $table->uuid('goods_receipt_id');
            
            // Product references
            $table->uuid('product_variant_id')->nullable();
            $table->string('raw_material_type', 255)->nullable();
            $table->string('item_description', 255);
            
            // Quantities
            $table->decimal('quantity_received', 10, 3);
            $table->string('unit', 255);
            
            // Costs
            $table->decimal('unit_cost', 10, 2);
            $table->decimal('total_cost', 15, 2);
            
            // Quality and notes
            $table->text('quality_notes')->nullable();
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
        Schema::dropIfExists('goods_receipt_items');
    }
};
