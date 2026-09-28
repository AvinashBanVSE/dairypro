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
     * TABLE: purchase_orders (16 columns)
     * PURPOSE: Purchase orders to suppliers
     * MULTI-TENANCY: Has business_id and branch_id
     */
    public function up(): void
    {
        Schema::create('purchase_orders', function (Blueprint $table) {
            // Primary key
            $table->uuid('id')->primary()->default(DB::raw('uuid_generate_v7()'));
            
            // Multi-tenancy
            $table->uuid('branch_id');
            
            // Supplier reference
            $table->uuid('supplier_id');
            
            // Order details
            $table->string('order_number', 255);
            $table->date('order_date');
            $table->date('expected_delivery_date')->nullable();
            
            // Status and amounts
            $table->string('status', 255)->default('draft');
            $table->decimal('total_amount', 15, 2)->default(0);
            $table->decimal('received_amount', 15, 2)->default(0);
            
            // Notes
            $table->text('notes')->nullable();
            
            // User tracking
            $table->uuid('created_by');
            $table->uuid('approved_by')->nullable();
            $table->timestamp('approved_at')->nullable();
            
            // Timestamps
            $table->timestamp('created_at')->nullable();
            $table->timestamp('updated_at')->nullable();
            
            // Multi-tenancy
            $table->uuid('business_id');
            
            // Unique constraint
            $table->unique('order_number');
            
            // Indexes
            $table->index(['supplier_id', 'order_date']);
            $table->index(['status', 'order_date']);
            $table->index(['branch_id', 'status']);
            $table->index(['business_id', 'order_date']);
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('purchase_orders');
    }
};
