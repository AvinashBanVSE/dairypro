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
     * GROUP: Billing & Invoicing
     * TABLE: payments (11 columns)
     * PURPOSE: Customer payment records
     * MULTI-TENANCY: Has business_id and branch_id
     */
    public function up(): void
    {
        Schema::create('payments', function (Blueprint $table) {
            // Primary key
            $table->uuid('id')->primary()->default(DB::raw('uuid_generate_v7()'));
            
            // Multi-tenancy
            $table->uuid('branch_id');
            
            // Customer reference
            $table->uuid('customer_id');
            
            // Payment details
            $table->decimal('amount', 10, 2);
            $table->string('payment_method', 255);
            $table->date('payment_date')->default(DB::raw('CURRENT_DATE'));
            $table->string('reference_number', 100)->nullable();
            $table->text('notes')->nullable();
            
            // Recorded by
            $table->uuid('recorded_by');
            
            // Timestamp
            $table->timestamp('created_at')->default(DB::raw('now()'));
            
            // Multi-tenancy
            $table->uuid('business_id');
            
            // Indexes
            $table->index('customer_id');
            $table->index('payment_date');
            $table->index(['customer_id', 'payment_date']);
            $table->index(['payment_method', 'payment_date']);
            $table->index(['recorded_by', 'payment_date']);
            $table->index(['business_id', 'payment_date']);
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('payments');
    }
};
