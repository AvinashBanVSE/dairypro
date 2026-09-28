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
     * TABLE: goods_receipts (13 columns)
     * PURPOSE: Goods received from suppliers
     * MULTI-TENANCY: Has business_id and branch_id
     */
    public function up(): void
    {
        Schema::create('goods_receipts', function (Blueprint $table) {
            // Primary key
            $table->uuid('id')->primary()->default(DB::raw('uuid_generate_v7()'));
            
            // Multi-tenancy
            $table->uuid('branch_id');
            
            // References
            $table->uuid('purchase_order_id')->nullable();
            $table->uuid('supplier_id');
            
            // Receipt details
            $table->string('receipt_number', 255);
            $table->date('receipt_date');
            $table->string('status', 255)->default('pending');
            $table->decimal('total_amount', 15, 2)->default(0);
            
            // Notes and tracking
            $table->text('notes')->nullable();
            $table->uuid('received_by');
            
            // Timestamps
            $table->timestamp('created_at')->nullable();
            $table->timestamp('updated_at')->nullable();
            
            // Multi-tenancy
            $table->uuid('business_id');
            
            // Unique constraint
            $table->unique('receipt_number');
            
            // Indexes
            $table->index(['supplier_id', 'receipt_date']);
            $table->index(['status', 'receipt_date']);
            $table->index(['branch_id', 'receipt_date']);
            $table->index(['business_id', 'receipt_date']);
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('goods_receipts');
    }
};
