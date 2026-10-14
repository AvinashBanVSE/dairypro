<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::table('product_variants', function (Blueprint $table) {
            $table->decimal('gst_rate', 5, 2)->nullable()->after('hsn_code');
        });

        Schema::table('invoice_items', function (Blueprint $table) {
            $table->string('hsn_code', 20)->nullable()->after('unit_price');
            $table->decimal('gst_rate', 5, 2)->nullable()->after('hsn_code');
            $table->decimal('tax_amount', 10, 2)->nullable()->after('gst_rate');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('invoice_items', function (Blueprint $table) {
            $table->dropColumn(['hsn_code', 'gst_rate', 'tax_amount']);
        });

        Schema::table('product_variants', function (Blueprint $table) {
            $table->dropColumn('gst_rate');
        });
    }
};
