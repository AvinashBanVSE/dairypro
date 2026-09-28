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
     * TABLE: supplier_monthly_statements (23 columns)
     * PURPOSE: Monthly statements for suppliers
     * MULTI-TENANCY: Has business_id and branch_id
     */
    public function up(): void
    {
        Schema::create('supplier_monthly_statements', function (Blueprint $table) {
            // Primary key
            $table->uuid('id')->primary()->default(DB::raw('uuid_generate_v7()'));
            
            // Multi-tenancy
            $table->uuid('branch_id');
            $table->uuid('business_id');
            
            // Supplier reference
            $table->uuid('supplier_id');
            
            // Statement details
            $table->string('statement_number', 255);
            $table->string('statement_month', 7);
            $table->date('statement_date');
            $table->date('period_start');
            $table->date('period_end');
            
            // Amounts
            $table->decimal('opening_balance', 15, 2)->default(0);
            $table->decimal('total_purchases', 15, 2)->default(0);
            $table->decimal('total_payments', 15, 2)->default(0);
            $table->decimal('total_adjustments', 15, 2)->default(0);
            $table->decimal('closing_balance', 15, 2)->default(0);
            
            // Status and timestamps
            $table->string('status', 255)->default('draft');
            $table->timestamp('generated_at')->nullable();
            $table->timestamp('sent_at')->nullable();
            $table->timestamp('acknowledged_at')->nullable();
            $table->timestamp('paid_at')->nullable();
            
            // Notes and tracking
            $table->text('notes')->nullable();
            $table->uuid('created_by');
            
            // Timestamps
            $table->timestamp('created_at')->nullable();
            $table->timestamp('updated_at')->nullable();
            
            // Unique constraints
            $table->unique('statement_number');
            $table->unique(['supplier_id', 'statement_month']);
            
            // Indexes
            $table->index(['supplier_id', 'statement_month']);
            $table->index(['status', 'statement_month']);
            $table->index('statement_date');
            $table->index(['business_id', 'supplier_id']);
            $table->index(['business_id', 'statement_month']);
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('supplier_monthly_statements');
    }
};
