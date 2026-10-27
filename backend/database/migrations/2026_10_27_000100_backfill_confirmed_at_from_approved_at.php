<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

/**
 * Backfill confirmed_at for POs that were confirmed before the service fix.
 *
 * CONFIRMATION FLOW CHANGE (2026-10-26)
 * -------------------------------------
 * Previously: draft -> sent -> confirmed
 * New flow:   draft -> confirmed
 *
 * The data migration 2026_10_26_000400 promoted existing 'sent' rows to
 * 'confirmed' and set confirmed_at = approved_at. However, POs confirmed
 * AFTER that migration ran (through the pre-fix confirmPurchaseOrder()
 * service) only set approved_at, leaving confirmed_at NULL.
 *
 * This migration backfills confirmed_at = approved_at for any confirmed
 * PO that has approved_at populated but confirmed_at NULL.
 *
 * Idempotent: WHERE clause ensures already-populated rows are untouched.
 */
return new class extends Migration
{
    public function up(): void
    {
        $count = DB::table('purchase_orders')
            ->where('status', 'confirmed')
            ->whereNotNull('approved_at')
            ->whereNull('confirmed_at')
            ->update([
                'confirmed_at' => DB::raw('approved_at'),
                'updated_at' => DB::raw('now()'),
            ]);

        if ($count > 0) {
            Log::info('Migration 2026_10_27_000100: Backfilled confirmed_at for ' . $count . ' confirmed purchase order(s).');
        }
    }

    /**
     * Safe to run: this is a one-way data fill, nothing to revert.
     */
    public function down(): void
    {
        // Intentionally empty: backfilling a timestamp is not safely reversible
        // without knowing the exact original value. Manual intervention only.
    }
};
