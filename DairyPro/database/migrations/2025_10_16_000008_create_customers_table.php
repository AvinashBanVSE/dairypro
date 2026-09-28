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
     * TABLE: customers (17 columns)
     * PURPOSE: Customer master data with location for route optimization
     * MULTI-TENANCY: Has business_id and branch_id
     * SOFT DELETE: Yes (deleted_at)
     */
    public function up(): void
    {
        Schema::create('customers', function (Blueprint $table) {
            // Primary key
            $table->uuid('id')->primary()->default(DB::raw('uuid_generate_v7()'));
            
            // Multi-tenancy
            $table->uuid('branch_id');
            
            // Customer information
            $table->string('customer_code', 50);
            $table->string('name', 255);
            $table->string('phone', 20);
            $table->string('alternate_phone', 20)->nullable();
            $table->text('address');
            
            // Location (for map integration and route optimization)
            $table->decimal('latitude', 10, 8)->nullable();
            $table->decimal('longitude', 11, 8)->nullable();
            
            // Customer type and balance
            $table->string('customer_type', 255)->default('retail');
            $table->decimal('current_balance', 10, 2)->default(0);
            
            // Status
            $table->boolean('is_active')->default(true);
            $table->date('join_date')->default(DB::raw('CURRENT_DATE'));
            
            // Timestamps
            $table->timestamp('created_at')->default(DB::raw('now()'));
            $table->timestamp('updated_at')->default(DB::raw('now()'));
            $table->timestamp('deleted_at')->nullable();
            
            // Multi-tenancy
            $table->uuid('business_id');
            
            // Unique constraint (composite)
            $table->unique(['customer_code', 'deleted_at']);
            
            // Indexes
            $table->index('customer_code');
            $table->index('branch_id');
            $table->index('phone');
            $table->index(['business_id', 'is_active']);
            $table->index('current_balance');
            $table->index('deleted_at');
            $table->index(['phone', 'branch_id']);
            $table->index(['customer_type', 'is_active']);
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('customers');
    }
};
