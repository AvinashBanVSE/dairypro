<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Prevent duplicate delivery generation (audit M3).
 *
 * A subscription must generate at most one delivery per date and slot; the
 * previous check-then-insert in DeliveryGeneratorService was not race-safe and
 * the deliveries table had no constraint enforcing uniqueness. A unique index
 * makes double generation impossible at the database layer.
 *
 * Manual ad-hoc deliveries (subscription_id IS NULL) are unaffected because
 * PostgreSQL treats NULLs as distinct in unique indexes.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('deliveries', function (Blueprint $table) {
            $table->unique(
                ['subscription_id', 'delivery_date', 'delivery_slot'],
                'deliveries_subscription_date_slot_unique'
            );
        });
    }

    public function down(): void
    {
        Schema::table('deliveries', function (Blueprint $table) {
            $table->dropUnique('deliveries_subscription_date_slot_unique');
        });
    }
};
