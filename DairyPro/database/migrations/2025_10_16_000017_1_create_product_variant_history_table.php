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
     * GROUP: Product Management
     * TABLE: product_variant_history (11 columns)
     * PURPOSE: Audit trail for product variant changes
     * MULTI-TENANCY: Audit table (no business_id needed)
     */
    public function up(): void
    {
        Schema::create('product_variant_history', function (Blueprint $table) {
            // Primary key
            $table->uuid('id')->primary()->default(DB::raw('uuid_generate_v7()'));
            
            // References
            $table->uuid('product_variant_id');
            $table->uuid('changed_by')->nullable();
            
            // Action and changes
            $table->string('action', 50);
            $table->json('old_values')->nullable();
            $table->json('new_values')->nullable();
            $table->json('changed_fields')->nullable();
            
            // Tracking information
            $table->string('ip_address', 45)->nullable();
            $table->text('user_agent')->nullable();
            $table->text('reason')->nullable();
            
            // Timestamp
            $table->timestamp('created_at')->default(DB::raw('now()'));
            
            // Indexes
            $table->index('product_variant_id');
            $table->index('changed_by');
            $table->index('action');
            $table->index('created_at');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('product_variant_history');
    }
};
