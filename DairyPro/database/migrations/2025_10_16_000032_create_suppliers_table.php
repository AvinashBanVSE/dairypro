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
     * TABLE: suppliers (20 columns)
     * PURPOSE: Supplier master data
     * MULTI-TENANCY: Has business_id and branch_id
     * SOFT DELETE: Yes (deleted_at)
     */
    public function up(): void
    {
        Schema::create('suppliers', function (Blueprint $table) {
            // Primary key
            $table->uuid('id')->primary()->default(DB::raw('uuid_generate_v7()'));
            
            // Multi-tenancy
            $table->uuid('branch_id');
            
            // Supplier information
            $table->string('supplier_code', 255);
            $table->string('name', 255);
            $table->string('contact_person', 255)->nullable();
            $table->string('phone', 255);
            $table->string('alternate_phone', 255)->nullable();
            $table->string('email', 255)->nullable();
            $table->text('address');
            
            // Supplier type and terms
            $table->string('supplier_type', 255);
            $table->string('payment_terms', 255);
            $table->integer('credit_days')->default(30);
            $table->decimal('credit_limit', 15, 2)->nullable();
            
            // Balance
            $table->decimal('current_balance', 15, 2)->default(0);
            
            // Status
            $table->boolean('is_active')->default(true);
            $table->text('notes')->nullable();
            
            // Timestamps
            $table->timestamp('created_at')->nullable();
            $table->timestamp('updated_at')->nullable();
            $table->timestamp('deleted_at')->nullable();
            
            // Multi-tenancy
            $table->uuid('business_id');
            
            // Unique constraint
            $table->unique(['supplier_code', 'deleted_at']);
            
            // Indexes
            $table->index(['branch_id', 'supplier_type']);
            $table->index(['branch_id', 'is_active']);
            $table->index('supplier_code');
            $table->index(['business_id', 'is_active']);
            $table->index('deleted_at');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('suppliers');
    }
};
