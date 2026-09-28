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
     * TABLE: adjustment_notes (11 columns)
     * PURPOSE: Credit/debit adjustment notes
     * MULTI-TENANCY: Has business_id and branch_id
     */
    public function up(): void
    {
        Schema::create('adjustment_notes', function (Blueprint $table) {
            // Primary key
            $table->uuid('id')->primary()->default(DB::raw('uuid_generate_v7()'));
            
            // Multi-tenancy
            $table->uuid('business_id');
            $table->uuid('branch_id');
            
            // References
            $table->uuid('customer_id');
            
            // Adjustment details
            $table->string('note_type', 255);
            $table->decimal('amount', 10, 2);
            $table->text('reason');
            $table->string('reference_type', 50)->nullable();
            $table->uuid('reference_id')->nullable();
            
            // Approval
            $table->uuid('approved_by');
            
            // Timestamp
            $table->timestamp('created_at')->default(DB::raw('now()'));
            
            // Indexes
            $table->index(['business_id', 'customer_id']);
            $table->index(['branch_id', 'customer_id']);
            $table->index(['business_id', 'note_type']);
            $table->index(['business_id', 'created_at']);
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('adjustment_notes');
    }
};
