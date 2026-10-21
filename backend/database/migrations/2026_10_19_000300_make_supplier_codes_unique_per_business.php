<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     *
     * GROUP: Multi-Tenancy Fix
     * TABLE: suppliers
     * PURPOSE: Make supplier codes unique per business instead of globally.
     *
     * Before: unique(['supplier_code', 'deleted_at']) — two different businesses
     *         could not share the same supplier code string.
     * After:  unique(['business_id', 'supplier_code', 'deleted_at']) — supplier
     *         codes are tenant-scoped, matching the CodeGeneratorService scope.
     */
    public function up(): void
    {
        Schema::table('suppliers', function (Blueprint $table) {
            $table->dropUnique('suppliers_supplier_code_deleted_at_unique');
            $table->unique(['business_id', 'supplier_code', 'deleted_at'], 'suppliers_biz_code_deleted_at_unique');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('suppliers', function (Blueprint $table) {
            $table->dropUnique('suppliers_biz_code_deleted_at_unique');
            $table->unique(['supplier_code', 'deleted_at']);
        });
    }
};