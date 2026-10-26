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
     * TABLE: goods_receipts
     * PURPOSE: Make receipt numbers unique per branch instead of globally.
     *
     * generateReceiptNumber() already scopes the sequence per branch
     * (GoodsReceiptService::generateReceiptNumber queries by branch_id), but the
     * DB constraint unique('receipt_number') is global — so the first GRN in a
     * second branch collides with the same-numbered GRN in the first branch and
     * the insert fails with a duplicate-key violation (observed live on the
     * Wagholi branch, 2026-10-26, GR2026100001 collision).
     *
     * Before: unique('receipt_number') — only one branch could ever hold a given GRN number.
     * After:  unique(['receipt_number', 'branch_id']) — each branch keeps its own GRN sequence.
     */
    public function up(): void
    {
        Schema::table('goods_receipts', function (Blueprint $table) {
            $table->dropUnique('goods_receipts_receipt_number_unique');
            $table->unique(['receipt_number', 'branch_id'], 'goods_receipts_branch_receipt_number_unique');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('goods_receipts', function (Blueprint $table) {
            $table->dropUnique('goods_receipts_branch_receipt_number_unique');
            $table->unique('receipt_number');
        });
    }
};
