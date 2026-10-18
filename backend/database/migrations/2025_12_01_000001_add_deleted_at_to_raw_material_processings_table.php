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
     * The deleted_at column is normally added by
     * 2025_11_06_000100_add_soft_deletes_to_core_entities, but keep this
     * migration idempotent so it can run on any database state.
     */
    public function up(): void
    {
        Schema::table('raw_material_processings', function (Blueprint $table) {
            if (! Schema::hasColumn('raw_material_processings', 'deleted_at')) {
                $table->timestamp('deleted_at')->nullable();
                $table->index('deleted_at');
            }
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('raw_material_processings', function (Blueprint $table) {
            if (Schema::hasColumn('raw_material_processings', 'deleted_at')) {
                $table->dropIndex(['deleted_at']);
                $table->dropColumn('deleted_at');
            }
        });
    }
};
