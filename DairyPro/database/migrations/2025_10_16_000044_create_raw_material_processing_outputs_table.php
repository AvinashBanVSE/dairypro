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
     * TABLE: raw_material_processing_outputs (9 columns)
     * PURPOSE: Output products from raw material processing
     * MULTI-TENANCY: Missing business_id
     */
    public function up(): void
    {
        Schema::create('raw_material_processing_outputs', function (Blueprint $table) {
            // Primary key
            $table->uuid('id')->primary()->default(DB::raw('uuid_generate_v7()'));
            
            // References
            $table->uuid('raw_material_processing_id');
            $table->uuid('product_variant_id');
            
            // Output details
            $table->decimal('output_quantity', 10, 3);
            $table->string('unit', 255);
            $table->decimal('conversion_rate', 8, 4);
            
            // Notes
            $table->text('notes')->nullable();
            
            // Timestamps
            $table->timestamp('created_at')->nullable();
            $table->timestamp('updated_at')->nullable();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('raw_material_processing_outputs');
    }
};
