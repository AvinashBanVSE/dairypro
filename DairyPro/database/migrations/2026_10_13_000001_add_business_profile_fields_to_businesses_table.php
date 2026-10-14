<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::table('businesses', function (Blueprint $table) {
            // Tax & legal information
            $table->string('gstin', 15)->nullable()->after('phone');
            $table->decimal('gst_rate', 5, 2)->nullable()->after('gstin');
            $table->string('pan', 10)->nullable()->after('gst_rate');
            $table->string('msme_number', 50)->nullable()->after('pan');

            // Address separation
            $table->text('registered_address')->nullable()->after('address');
            $table->text('billing_address')->nullable()->after('registered_address');

            // Payment & banking
            $table->string('bank_name', 255)->nullable()->after('billing_address');
            $table->text('bank_account_number')->nullable()->after('bank_name');
            $table->string('bank_ifsc', 11)->nullable()->after('bank_account_number');
            $table->string('upi_id', 255)->nullable()->after('bank_ifsc');

            // Branding
            $table->string('logo_path', 500)->nullable()->after('upi_id');
            $table->string('signature_path', 500)->nullable()->after('logo_path');

            // Invoice customization
            $table->text('invoice_terms')->nullable()->after('signature_path');
            $table->text('invoice_footer')->nullable()->after('invoice_terms');
        });

        // Migrate existing settings JSON to typed columns
        $this->migrateExistingSettings();
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('businesses', function (Blueprint $table) {
            $table->dropColumn([
                'gstin',
                'gst_rate',
                'pan',
                'msme_number',
                'registered_address',
                'billing_address',
                'bank_name',
                'bank_account_number',
                'bank_ifsc',
                'upi_id',
                'logo_path',
                'signature_path',
                'invoice_terms',
                'invoice_footer',
            ]);
        });
    }

    /**
     * Copy known settings from the JSON settings column into typed columns.
     */
    private function migrateExistingSettings(): void
    {
        $businesses = DB::table('businesses')
            ->whereNotNull('settings')
            ->whereRaw("settings::text != '{}' AND settings::text != ''")
            ->select('id', 'settings')
            ->get();

        foreach ($businesses as $business) {
            $settings = json_decode($business->settings, true);
            if (! is_array($settings)) {
                continue;
            }

            $updates = [];

            if (! empty($settings['gstin'])) {
                $updates['gstin'] = $settings['gstin'];
            }
            if (isset($settings['gst_rate']) && $settings['gst_rate'] !== '') {
                $updates['gst_rate'] = (float) $settings['gst_rate'];
            }
            if (! empty($settings['pan'])) {
                $updates['pan'] = $settings['pan'];
            }
            if (! empty($settings['upi_id'])) {
                $updates['upi_id'] = $settings['upi_id'];
            }
            if (! empty($settings['bank']) && is_array($settings['bank'])) {
                $bank = $settings['bank'];
                if (! empty($bank['name'])) {
                    $updates['bank_name'] = $bank['name'];
                }
                if (! empty($bank['account'])) {
                    $updates['bank_account_number'] = $bank['account'];
                }
                if (! empty($bank['ifsc'])) {
                    $updates['bank_ifsc'] = $bank['ifsc'];
                }
            }
            if (! empty($settings['invoice_terms'])) {
                $updates['invoice_terms'] = $settings['invoice_terms'];
            }
            if (! empty($settings['invoice_footer'])) {
                $updates['invoice_footer'] = $settings['invoice_footer'];
            }

            if ($updates !== []) {
                DB::table('businesses')->where('id', $business->id)->update($updates);
            }
        }
    }
};
