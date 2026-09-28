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
     * TABLE: counter_sales (10 columns)
     * PURPOSE: POS transaction headers
     * MULTI-TENANCY: Has business_id and branch_id
     */
    public function up(): void
    {
        Schema::create('counter_sales', function (Blueprint $table) {
            // Primary key
            $table->uuid('id')->primary()->default(DB::raw('uuid_generate_v7()'));
            
            // Multi-tenancy
            $table->uuid('branch_id');
            $table->uuid('business_id');
            
            // Customer reference (optional for walk-in)
            $table->uuid('customer_id')->nullable();
            
            // Sale details
            $table->date('sale_date')->default(DB::raw('CURRENT_DATE'));
            $table->decimal('total_amount', 10, 2);
            $table->string('payment_method', 255)->nullable();
            $table->string('payment_status', 255)->default('paid');
            
            // Created by
            $table->uuid('created_by');
            
            // Timestamp
            $table->timestamp('created_at')->default(DB::raw('now()'));
            
            // Indexes
            $table->index('sale_date');
            $table->index('customer_id');
            $table->index('branch_id');
            $table->index(['sale_date', 'branch_id']);
            $table->index(['customer_id', 'sale_date']);
            $table->index(['payment_status', 'branch_id']);
            $table->index(['business_id', 'sale_date']);
            $table->index(['business_id', 'branch_id']);
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('counter_sales');
    }
};
