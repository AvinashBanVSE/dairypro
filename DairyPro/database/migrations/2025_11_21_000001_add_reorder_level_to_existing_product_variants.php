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
     * This migration adds the reorder_level column to existing product_variants
     * if the table already exists and has data. This is separate from the main
     * create_product_variants migration to handle existing deployments.
     */
    public function up(): void
    {
        // Check if column doesn't exist (for existing deployments)
        if (Schema::hasTable('product_variants') && !Schema::hasColumn('product_variants', 'reorder_level')) {
            Schema::table('product_variants', function (Blueprint $table) {
                $table->integer('reorder_level')
                      ->nullable()
                      ->default(10)
                      ->after('hsn_code')
                      ->comment('Minimum stock level before reorder alert');
                
                // Add index for inventory alerts
                $table->index(['branch_id', 'reorder_level']);
            });
            
            // Update existing products with default reorder level
            DB::table('product_variants')
                ->whereNull('reorder_level')
                ->update(['reorder_level' => 10]);
        }
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        if (Schema::hasColumn('product_variants', 'reorder_level')) {
            Schema::table('product_variants', function (Blueprint $table) {
                $table->dropIndex(['branch_id', 'reorder_level']);
                $table->dropColumn('reorder_level');
            });
        }
    }
};
