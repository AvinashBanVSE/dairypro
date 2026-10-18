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
     * Add deleted_at (soft deletes) to core entities that are deleted via controllers/services.
     */
    public function up(): void
    {
        $tables = [
            'purchase_orders',
            'purchase_order_items',
            'brands',
            'categories',
            'subcategories',
            'goods_receipts',
            'goods_receipt_items',
            'raw_material_processings',
        ];

        foreach ($tables as $tblName) {
            Schema::table($tblName, function (Blueprint $table) use ($tblName) {
                if (! Schema::hasColumn($tblName, 'deleted_at')) {
                    $table->timestamp('deleted_at')->nullable();
                    $table->index('deleted_at');
                }
            });
        }
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        $tables = [
            'purchase_orders',
            'purchase_order_items',
            'brands',
            'categories',
            'subcategories',
            'goods_receipts',
            'goods_receipt_items',
            'raw_material_processings',
        ];

        foreach ($tables as $tblName) {
            Schema::table($tblName, function (Blueprint $table) use ($tblName) {
                if (Schema::hasColumn($tblName, 'deleted_at')) {
                    $table->dropIndex(['deleted_at']);
                    $table->dropColumn('deleted_at');
                }
            });
        }
    }
};
