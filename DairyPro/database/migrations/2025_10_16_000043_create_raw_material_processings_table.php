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
     * GROUP: Production/Processing
     * TABLE: raw_material_processings (15 columns)
     * PURPOSE: Raw material processing records
     * MULTI-TENANCY: Has business_id and branch_id
     */
    public function up(): void
    {
        Schema::create('raw_material_processings', function (Blueprint $table) {
            // Primary key
            $table->uuid('id')->primary()->default(DB::raw('uuid_generate_v7()'));
            
            // Multi-tenancy
            $table->uuid('branch_id');
            $table->uuid('business_id');
            
            // References
            $table->uuid('goods_receipt_id');
            
            // Raw material details
            $table->string('raw_material_type', 255);
            $table->decimal('raw_quantity', 10, 3);
            $table->string('raw_unit', 255);
            $table->date('processing_date');
            
            // Wastage
            $table->decimal('wastage_quantity', 10, 3)->default(0);
            $table->decimal('wastage_percentage', 5, 2)->default(0);
            $table->text('wastage_reason')->nullable();
            
            // Notes and tracking
            $table->text('processing_notes')->nullable();
            $table->uuid('processed_by');
            
            // Timestamps
            $table->timestamp('created_at')->nullable();
            $table->timestamp('updated_at')->nullable();
            
            // Indexes
            $table->index(['branch_id', 'processing_date']);
            $table->index('goods_receipt_id');
            $table->index('processing_date');
            $table->index(['business_id', 'processing_date']);
            $table->index(['business_id', 'branch_id']);
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('raw_material_processings');
    }
};
