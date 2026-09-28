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
     * GROUP: Inventory Management
     * TABLE: stock_movements (13 columns)
     * PURPOSE: Inventory movement audit trail
     * MULTI-TENANCY: Has business_id and branch_id
     */
    public function up(): void
    {
        Schema::create('stock_movements', function (Blueprint $table) {
            // Primary key
            $table->uuid('id')->primary()->default(DB::raw('uuid_generate_v7()'));
            
            // Multi-tenancy
            $table->uuid('branch_id');
            
            // References
            $table->uuid('inventory_id');
            
            // Movement details
            $table->string('movement_type', 255);
            $table->string('reference_type', 50)->nullable();
            $table->uuid('reference_id')->nullable();
            
            // Quantities
            $table->integer('package_change');
            $table->integer('package_count_before');
            $table->integer('package_count_after');
            
            // Notes and tracking
            $table->text('reason')->nullable();
            $table->uuid('created_by')->nullable();
            
            // Timestamp
            $table->timestamp('created_at')->default(DB::raw('now()'));
            
            // Multi-tenancy
            $table->uuid('business_id');
            
            // Indexes
            $table->index(['reference_type', 'reference_id']);
            $table->index('created_at');
            $table->index(['inventory_id', 'created_at']);
            $table->index(['movement_type', 'created_at']);
            $table->index(['created_by', 'created_at']);
            $table->index('business_id');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('stock_movements');
    }
};
