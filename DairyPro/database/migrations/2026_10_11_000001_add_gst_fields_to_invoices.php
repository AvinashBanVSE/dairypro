<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Add optional GST fields to invoices.
 *
 * GST is optional per the audit (C1): only businesses that have registered
 * GST details (GSTIN + rate in business.settings) are billed with tax.
 * tax_amount = applied tax on the invoice; gst_rate = the percent rate used,
 * stored so historical invoices remain auditable even if the business rate
 * changes later. For non-GST businesses both remain 0/null and the total
 * behaviour is unchanged.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('invoices', function (Blueprint $table) {
            $table->decimal('tax_amount', 10, 2)->default(0.00)->after('total_amount');
            $table->decimal('gst_rate', 5, 2)->nullable()->after('tax_amount');
        });
    }

    public function down(): void
    {
        Schema::table('invoices', function (Blueprint $table) {
            $table->dropColumn(['tax_amount', 'gst_rate']);
        });
    }
};
