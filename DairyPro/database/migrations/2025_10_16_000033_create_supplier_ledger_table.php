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
     * TABLE: supplier_ledger (16 columns)
     * PURPOSE: Double-entry accounting ledger for suppliers
     * MULTI-TENANCY: Has business_id and branch_id
     */
    public function up(): void
    {
        Schema::create('supplier_ledger', function (Blueprint $table) {
            // Primary key
            $table->uuid('id')->primary()->default(DB::raw('uuid_generate_v7()'));
            
            // Multi-tenancy
            $table->uuid('branch_id');
            $table->uuid('business_id');
            
            // References
            $table->uuid('supplier_id');
            
            // Transaction details
            $table->date('transaction_date');
            $table->string('transaction_type', 255);
            $table->string('reference_type', 255);
            $table->uuid('reference_id')->nullable();
            $table->string('description', 255);
            
            // Amounts
            $table->decimal('debit_amount', 15, 2)->default(0);
            $table->decimal('credit_amount', 15, 2)->default(0);
            $table->decimal('balance', 15, 2);
            
            // Notes and tracking
            $table->text('notes')->nullable();
            $table->uuid('created_by');
            
            // Timestamps
            $table->timestamp('created_at')->nullable();
            $table->timestamp('updated_at')->nullable();
            
            // Indexes
            $table->index(['supplier_id', 'transaction_date']);
            $table->index(['reference_type', 'reference_id']);
            $table->index('transaction_date');
            $table->index(['business_id', 'supplier_id']);
            $table->index(['business_id', 'transaction_date']);
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('supplier_ledger');
    }
};
