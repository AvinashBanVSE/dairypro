<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Database\Schema\Blueprint;

return new class extends Migration
{
    /**
     * Run the migrations.
     * 
     * PURPOSE: Migrate categories from brand-owned to many-to-many relationship
     * STEPS:
     * 1. Deduplicate categories per branch (keep unique names)
     * 2. Populate brand_categories junction table
     * 3. Update subcategories to reference consolidated categories
     * 4. Remove brand_id column from categories table
     */
    public function up(): void
    {
        // Step 1: Create temporary mapping table
        DB::statement('CREATE TEMP TABLE _category_migration_map (
            old_category_id UUID,
            new_category_id UUID,
            brand_id UUID,
            branch_id UUID,
            business_id UUID
        )');
        
        // Step 2: For each branch, identify unique category names and map old IDs to new IDs
        // Keep the oldest category for each unique name per branch
        DB::statement("
            INSERT INTO _category_migration_map (old_category_id, new_category_id, brand_id, branch_id, business_id)
            SELECT 
                c1.id as old_category_id,
                (
                    SELECT c2.id 
                    FROM categories c2 
                    WHERE c2.name = c1.name 
                    AND c2.branch_id = c1.branch_id
                    ORDER BY c2.created_at ASC
                    LIMIT 1
                ) as new_category_id,
                c1.brand_id,
                c1.branch_id,
                c1.business_id
            FROM categories c1
        ");
        
        // Step 3: Populate brand_categories junction table with brand-category associations
        // Group by to avoid duplicate entries
        DB::statement("
            INSERT INTO brand_categories (id, brand_id, category_id, branch_id, business_id, created_at)
            SELECT 
                uuid_generate_v7() as id,
                m.brand_id,
                m.new_category_id as category_id,
                m.branch_id,
                m.business_id,
                now() as created_at
            FROM _category_migration_map m
            GROUP BY m.brand_id, m.new_category_id, m.branch_id, m.business_id
        ");
        
        // Step 4: Update subcategories to point to consolidated categories
        DB::statement("
            UPDATE subcategories s
            SET category_id = m.new_category_id
            FROM _category_migration_map m
            WHERE s.category_id = m.old_category_id
        ");
        
        // Step 5: Delete duplicate categories (keep only the consolidated ones)
        DB::statement("
            DELETE FROM categories c
            WHERE c.id NOT IN (
                SELECT DISTINCT new_category_id FROM _category_migration_map
            )
        ");
        
        // Step 6: Remove brand_id column from categories table
        Schema::table('categories', function (Blueprint $table) {
            // Drop foreign key constraint first
            $table->dropForeign(['brand_id']);
            
            // Drop unique constraint
            $table->dropUnique(['branch_id', 'brand_id', 'name']);
            
            // Drop the column
            $table->dropColumn('brand_id');
            
            // Add new unique constraint (branch + name only)
            $table->unique(['branch_id', 'name']);
        });
        
        // Temp table will be dropped automatically at end of transaction
    }

    /**
     * Reverse the migrations.
     * 
     * WARNING: This rollback is complex and may result in data loss
     * It's recommended to restore from backup instead
     */
    public function down(): void
    {
        // Step 1: Re-add brand_id column to categories
        Schema::table('categories', function (Blueprint $table) {
            $table->uuid('brand_id')->nullable()->after('branch_id');
        });
        
        // Step 2: Restore brand_id values from brand_categories
        // Take the first brand association for each category
        DB::statement("
            UPDATE categories c
            SET brand_id = (
                SELECT bc.brand_id 
                FROM brand_categories bc 
                WHERE bc.category_id = c.id 
                ORDER BY bc.created_at ASC
                LIMIT 1
            )
        ");
        
        // Step 3: Make brand_id non-nullable
        DB::statement("
            ALTER TABLE categories 
            ALTER COLUMN brand_id SET NOT NULL
        ");
        
        // Step 4: Restore foreign key and unique constraint
        Schema::table('categories', function (Blueprint $table) {
            $table->dropUnique(['branch_id', 'name']);
            $table->foreign('brand_id')->references('id')->on('brands')
                  ->onUpdate('NO ACTION')->onDelete('CASCADE');
            $table->unique(['branch_id', 'brand_id', 'name']);
        });
        
        // Step 5: Drop junction table
        Schema::dropIfExists('brand_categories');
        
        // Note: This rollback will lose multiple brand associations per category
        // Only the first brand association is restored
    }
};
