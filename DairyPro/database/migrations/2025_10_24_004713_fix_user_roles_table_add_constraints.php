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
     * Fix user_roles table by adding:
     * - Primary key (id)
     * - NOT NULL constraint on role field
     * - Unique constraint on (user_id, role) to prevent duplicate role assignments
     * - Foreign key constraint to users table
     */
    public function up(): void
    {
        // First, clean up any NULL roles or duplicate entries
        DB::statement('DELETE FROM user_roles WHERE role IS NULL');
        
        // Remove duplicate role assignments (keep only the first one)
        DB::statement("
            DELETE FROM user_roles a
            USING user_roles b
            WHERE a.ctid < b.ctid
            AND a.user_id = b.user_id
            AND a.role = b.role
        ");
        
        Schema::table('user_roles', function (Blueprint $table) {
            // Add primary key
            $table->id()->first();
            
            // Change role from TEXT nullable to VARCHAR(50) NOT NULL
            // This is done via raw SQL for PostgreSQL
        });
        
        // Alter role column to NOT NULL and VARCHAR
        DB::statement('ALTER TABLE user_roles ALTER COLUMN role TYPE VARCHAR(50)');
        DB::statement('ALTER TABLE user_roles ALTER COLUMN role SET NOT NULL');
        
        // Add unique constraint to prevent duplicate role assignments
        Schema::table('user_roles', function (Blueprint $table) {
            $table->unique(['user_id', 'role'], 'user_roles_user_id_role_unique');
        });
        
        // Add foreign key constraint (if it doesn't already exist)
        // Note: The foreign key may already exist from add_all_foreign_keys migration
        $foreignKeyExists = DB::selectOne("
            SELECT constraint_name 
            FROM information_schema.table_constraints 
            WHERE table_name = 'user_roles' 
            AND constraint_type = 'FOREIGN KEY'
            AND constraint_name LIKE '%user_id%'
        ");
        
        if (!$foreignKeyExists) {
            Schema::table('user_roles', function (Blueprint $table) {
                $table->foreign('user_id')
                      ->references('id')
                      ->on('users')
                      ->onDelete('cascade');
            });
        }
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('user_roles', function (Blueprint $table) {
            // Drop foreign key
            $table->dropForeign(['user_id']);
            
            // Drop unique constraint
            $table->dropUnique('user_roles_user_id_role_unique');
            
            // Drop primary key (id column will be removed)
            $table->dropColumn('id');
        });
        
        // Revert role column changes
        DB::statement('ALTER TABLE user_roles ALTER COLUMN role DROP NOT NULL');
        DB::statement('ALTER TABLE user_roles ALTER COLUMN role TYPE TEXT');
    }
};
