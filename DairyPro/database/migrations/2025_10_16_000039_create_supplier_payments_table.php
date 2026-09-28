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
     * TABLE: supplier_payments (13 columns)
     * PURPOSE: Individual supplier payment transactions
     * MULTI-TENANCY: Has business_id and branch_id
     */
    public function up(): void
    {
        Schema::create('supplier_payments', function (Blueprint $table) {
            // Primary key
            $table->uuid('id')->primary()->default(DB::raw('uuid_generate_v7()'));
            
            // Multi-tenancy
            $table->uuid('branch_id');
            $table->uuid('business_id');
            
            // References
            $table->uuid('supplier_id');
            
            // Payment details
            $table->string('payment_number', 255);
            $table->date('payment_date');
            $table->decimal('amount', 15, 2);
            $table->string('payment_method', 255);
            $table->string('reference_number', 255)->nullable();
            $table->text('notes')->nullable();
            
            // Tracking
            $table->uuid('recorded_by');
            
            // Timestamps
            $table->timestamp('created_at')->nullable();
            $table->timestamp('updated_at')->nullable();
            
            // Unique constraint
            $table->unique('payment_number');
            
            // Indexes
            $table->index(['supplier_id', 'payment_date']);
            $table->index('payment_date');
            $table->index(['business_id', 'supplier_id']);
            $table->index(['business_id', 'payment_date']);
            $table->index(['branch_id', 'payment_date']);
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('supplier_payments');
    }
};
