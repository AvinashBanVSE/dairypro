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
     * TABLE: invoice_items (12 columns)
     * PURPOSE: Invoice line items
     * MULTI-TENANCY: Has business_id and branch_id
     */
    public function up(): void
    {
        Schema::create('invoice_items', function (Blueprint $table) {
            // Primary key
            $table->uuid('id')->primary()->default(DB::raw('uuid_generate_v7()'));
            
            // Multi-tenancy
            $table->uuid('branch_id');
            $table->uuid('business_id');
            
            // Invoice reference
            $table->uuid('invoice_id');
            
            // Item details
            $table->string('item_type', 255);
            $table->uuid('reference_id');
            $table->date('item_date');
            $table->text('description')->nullable();
            
            // Amounts
            $table->decimal('quantity', 10, 3)->nullable();
            $table->decimal('unit_price', 10, 2)->nullable();
            $table->decimal('amount', 10, 2);
            
            // Timestamp
            $table->timestamp('created_at')->default(DB::raw('now()'));
            
            // Indexes
            $table->index(['business_id', 'invoice_id']);
            $table->index(['business_id', 'item_date']);
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('invoice_items');
    }
};
