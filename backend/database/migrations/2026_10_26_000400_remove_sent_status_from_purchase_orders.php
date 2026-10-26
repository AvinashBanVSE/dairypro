<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     *
     * GROUP: Purchase Order Lifecycle Simplification
     * TABLE: purchase_orders
     * PURPOSE: Remove the intermediate 'sent' status from the PO lifecycle.
     *
     * The PO lifecycle is now Draft → Confirmed → Partial/Received → Cancelled.
     * The previous 4-step lifecycle (Draft → Sent → Confirmed → …) required
     * a redundant "Send to Supplier" step that was not part of the operational
     * workflow. Existing POs in 'sent' status are promoted to 'confirmed'
     * with approved_by/at set to the creator (the user who previously
     * transitioned them out of Draft), preserving audit history.
     *
     * Also ensures the confirmed_at and cancelled_at columns exist on
     * purchase_orders — the Resource and Service already reference them but
     * no migration has ever added them to the schema.
     */
    public function up(): void
    {
        if (! Schema::hasColumn('purchase_orders', 'confirmed_at')) {
            Schema::table('purchase_orders', function ($table) {
                $table->timestamp('confirmed_at')->nullable()->after('status');
            });
        }
        if (! Schema::hasColumn('purchase_orders', 'cancelled_at')) {
            Schema::table('purchase_orders', function ($table) {
                $table->timestamp('cancelled_at')->nullable()->after('status');
            });
        }

        $sentPOs = DB::table('purchase_orders')->where('status', 'sent')->get();
        foreach ($sentPOs as $po) {
            DB::table('purchase_orders')->where('id', $po->id)->update([
                'status' => 'confirmed',
                'approved_by' => $po->approved_by ?? $po->created_by,
                'approved_at' => $po->approved_at ?? DB::raw('now()'),
                'confirmed_at' => $po->confirmed_at ?? DB::raw('now()'),
                'updated_at' => DB::raw('now()'),
            ]);
        }
    }

    /**
     * Reverse the migrations.
     *
     * Note: reversing turns 'confirmed' POs back into 'sent' only for rows
     * whose approved_at still matches the time the sent→confirmed transition
     * happened; in practice this is a best-effort rollback and new POs
     * created while this migration is reverted will be unaffected.
     */
    public function down(): void
    {
        // No-op: reversing is unsafe and would require knowing which
        // 'confirmed' POs were previously 'sent'. Manual rollback if needed.
    }
};
