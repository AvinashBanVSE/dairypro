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
     * TABLE: invoices (16 columns)
     * PURPOSE: Monthly invoices for postpaid customers
     * MULTI-TENANCY: Has business_id and branch_id
     */
    public function up(): void
    {
        Schema::create('invoices', function (Blueprint $table) {
            // Primary key
            $table->uuid('id')->primary()->default(DB::raw('uuid_generate_v7()'));
            
            // Multi-tenancy
            $table->uuid('branch_id');
            
            // Customer reference
            $table->uuid('customer_id');
            
            // Invoice details
            $table->string('invoice_number', 50);
            $table->string('invoice_month', 7);
            $table->date('billing_period_start');
            $table->date('billing_period_end');
            
            // Amounts
            $table->decimal('total_amount', 10, 2);
            $table->decimal('paid_amount', 10, 2)->default(0);
            $table->decimal('balance', 10, 2);
            
            // Status and dates
            $table->string('status', 255)->default('draft');
            $table->timestamp('issued_at')->nullable();
            $table->date('due_date')->nullable();
            
            // Timestamps
            $table->timestamp('created_at')->default(DB::raw('now()'));
            $table->timestamp('updated_at')->default(DB::raw('now()'));
            
            // Multi-tenancy
            $table->uuid('business_id');
            
            // Unique constraints
            $table->unique('invoice_number');
            $table->unique(['customer_id', 'invoice_month']);
            
            // Indexes
            $table->index('invoice_number');
            $table->index('invoice_month');
            $table->index('customer_id');
            $table->index(['customer_id', 'status']);
            $table->index(['due_date', 'status']);
            $table->index(['invoice_month', 'customer_id']);
            $table->index(['business_id', 'invoice_month']);
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('invoices');
    }
};
