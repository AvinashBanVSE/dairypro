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
     * PURPOSE: Add an explicit processed_at timestamp to goods_receipts so the
     * resource serializer (which references processed_at) actually resolves to
     * a real column and the UI can display "when was this GR processed".
     *
     * Before: no column, GoodsReceiptResource emitted null always.
     * After:  column exists, backfilled from updated_at on rows already marked
     *         status='processed', and set to now() whenever status flips to
     *         'processed' going forward.
     */
    public function up(): void
    {
        Schema::table('goods_receipts', function (Blueprint $table) {
            $table->timestamp('processed_at')->nullable()->after('status');
        });

        // Backfill existing processed rows so the audit trail is not lost.
        \Illuminate\Support\Facades\DB::table('goods_receipts')
            ->where('status', 'processed')
            ->whereNull('processed_at')
            ->update(['processed_at' => \Illuminate\Support\Facades\DB::raw('updated_at')]);
    }

    public function down(): void
    {
        Schema::table('goods_receipts', function (Blueprint $table) {
            $table->dropColumn('processed_at');
        });
    }
};
