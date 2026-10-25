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
     * TABLE: purchase_orders
     * PURPOSE: Make order numbers unique per branch instead of globally.
     *
     * generateOrderNumber() already scopes the sequence per branch
     * (PurchaseOrderService::generateOrderNumber queries by branch_id), but the
     * DB constraint unique('order_number') is global — so the first PO in a
     * second branch collides with the same-numbered PO in the first branch and
     * the insert fails with a duplicate-key violation (observed live on the
     * Wagholi branch, 2026-10-26).
     *
     * Before: unique('order_number') — only one branch could ever hold a given PO number.
     * After:  unique(['order_number', 'branch_id']) — each branch keeps its own PO sequence.
     */
    public function up(): void
    {
        Schema::table('purchase_orders', function (Blueprint $table) {
            $table->dropUnique('purchase_orders_order_number_unique');
            $table->unique(['order_number', 'branch_id'], 'purchase_orders_branch_order_number_unique');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('purchase_orders', function (Blueprint $table) {
            $table->dropUnique('purchase_orders_branch_order_number_unique');
            $table->unique('order_number');
        });
    }
};
