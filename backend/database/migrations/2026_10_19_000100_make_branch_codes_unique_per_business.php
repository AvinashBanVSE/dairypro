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
     * TABLE: branches
     * PURPOSE: Make branch codes unique per business instead of globally.
     *
     * Before: unique(['code', 'deleted_at']) — two different businesses could not
     *         both have a branch coded e.g. "MAIN" (caused default-branch failures).
     * After:  unique(['business_id', 'code', 'deleted_at']) — code is scoped to the
     *         owning business, matching how customers/suppliers scope their codes.
     */
    public function up(): void
    {
        Schema::table('branches', function (Blueprint $table) {
            $table->dropUnique('branches_code_deleted_at_unique');
            $table->unique(['business_id', 'code', 'deleted_at'], 'branches_business_code_deleted_at_unique');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('branches', function (Blueprint $table) {
            $table->dropUnique('branches_business_code_deleted_at_unique');
            $table->unique(['code', 'deleted_at']);
        });
    }
};