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
     * TABLE: customers
     * PURPOSE: Make customer codes unique per business instead of globally.
     *
     * Before: unique(['customer_code', 'deleted_at']) — two different businesses
     *         could not share the same customer code string.
     * After:  unique(['business_id', 'customer_code', 'deleted_at']) — customer
     *         codes are tenant-scoped, matching the CodeGeneratorService scope.
     */
    public function up(): void
    {
        Schema::table('customers', function (Blueprint $table) {
            $table->dropUnique('customers_customer_code_deleted_at_unique');
            $table->unique(['business_id', 'customer_code', 'deleted_at'], 'customers_biz_code_deleted_at_unique');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('customers', function (Blueprint $table) {
            $table->dropUnique('customers_biz_code_deleted_at_unique');
            $table->unique(['customer_code', 'deleted_at']);
        });
    }
};