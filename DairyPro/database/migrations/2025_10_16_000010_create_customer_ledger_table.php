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
     * GROUP: Customer Management
     * TABLE: customer_ledger (13 columns)
     * PURPOSE: Double-entry accounting ledger for customers
     * MULTI-TENANCY: Has business_id and branch_id
     */
    public function up(): void
    {
        Schema::create('customer_ledger', function (Blueprint $table) {
            // Primary key
            $table->uuid('id')->primary()->default(DB::raw('uuid_generate_v7()'));
            
            // Multi-tenancy
            $table->uuid('branch_id');
            $table->uuid('business_id');
            
            // References
            $table->uuid('customer_id');
            
            // Transaction details
            $table->date('transaction_date');
            $table->string('transaction_type', 255);
            $table->string('reference_type', 50)->nullable();
            $table->uuid('reference_id')->nullable();
            $table->text('description')->nullable();
            
            // Amounts
            $table->decimal('debit_amount', 10, 2)->default(0);
            $table->decimal('credit_amount', 10, 2)->default(0);
            $table->decimal('balance', 10, 2);
            
            // Timestamp
            $table->timestamp('created_at')->default(DB::raw('now()'));
            
            // Indexes
            $table->index(['customer_id', 'transaction_date']);
            $table->index(['reference_type', 'reference_id']);
            $table->index(['customer_id', 'created_at']);
            $table->index(['transaction_type', 'customer_id']);
            $table->index(['business_id', 'customer_id']);
            $table->index(['business_id', 'transaction_date']);
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('customer_ledger');
    }
};
