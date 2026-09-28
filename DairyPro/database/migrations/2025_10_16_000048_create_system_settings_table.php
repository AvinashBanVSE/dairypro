<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    /**
     * Run the migrations.
     * 
     * GROUP: Audit & Logging
     * TABLE: system_settings (11 columns)
     * PURPOSE: System-wide and business-specific configuration settings with encryption support
     * MULTI-TENANCY: Supports both global (business_id=null) and business-specific settings
     * SECURITY: encrypted column for sensitive data like API keys
     */
    public function up(): void
    {
        Schema::create('system_settings', function (Blueprint $table) {
            // Primary key
            $table->uuid('id')->primary()->default(DB::raw('uuid_generate_v7()'));
            
            // Multi-tenancy (nullable for global settings)
            $table->uuid('business_id')->nullable();
            
            // Setting details
            $table->string('setting_key', 100);
            $table->text('setting_value')->nullable();
            $table->text('encrypted')->nullable()->comment('Encrypted value for sensitive data (API keys, passwords)');
            $table->string('setting_type', 255);
            $table->text('description')->nullable();
            
            // Status and metadata
            $table->boolean('is_active')->default(true);
            $table->json('metadata')->nullable()->comment('Additional configuration options');
            
            // Tracking
            $table->uuid('updated_by')->nullable();
            $table->timestamp('created_at')->default(DB::raw('now()'));
            $table->timestamp('updated_at')->default(DB::raw('now()'));
            
            // Unique constraint: key must be unique per business (or global)
            $table->unique(['setting_key', 'business_id']);
            
            // Indexes
            $table->index('business_id');
            $table->index(['setting_key', 'is_active']);
            $table->index('setting_type');
        });

        // Insert default Ola Maps integration settings
        DB::table('system_settings')->insert([
            [
                'id' => DB::raw('uuid_generate_v7()'),
                'business_id' => null, // Global setting
                'setting_key' => 'ola_maps_client_id',
                'setting_value' => null,
                'encrypted' => null,
                'setting_type' => 'encrypted',
                'description' => 'Ola Maps OAuth 2.0 Client ID. Get credentials from https://maps.olakrutrim.com/docs/auth',
                'is_active' => true,
                'metadata' => json_encode([
                    'provider' => 'ola_maps',
                    'docs_url' => 'https://maps.olakrutrim.com/docs/auth',
                    'required' => true,
                    'category' => 'integrations',
                    'display_name' => 'Ola Maps Client ID',
                    'placeholder' => 'Enter your Ola Maps Client ID',
                ]),
                'updated_by' => null,
                'created_at' => DB::raw('now()'),
                'updated_at' => DB::raw('now()'),
            ],
            [
                'id' => DB::raw('uuid_generate_v7()'),
                'business_id' => null,
                'setting_key' => 'ola_maps_client_secret',
                'setting_value' => null,
                'encrypted' => null,
                'setting_type' => 'encrypted',
                'description' => 'Ola Maps OAuth 2.0 Client Secret. Keep this secure!',
                'is_active' => true,
                'metadata' => json_encode([
                    'provider' => 'ola_maps',
                    'required' => true,
                    'category' => 'integrations',
                    'display_name' => 'Ola Maps Client Secret',
                    'placeholder' => 'Enter your Ola Maps Client Secret',
                ]),
                'updated_by' => null,
                'created_at' => DB::raw('now()'),
                'updated_at' => DB::raw('now()'),
            ],
            [
                'id' => DB::raw('uuid_generate_v7()'),
                'business_id' => null,
                'setting_key' => 'ola_maps_api_key',
                'setting_value' => null,
                'encrypted' => null,
                'setting_type' => 'encrypted',
                'description' => 'Ola Maps API Key (query parameter method). Alternative to OAuth 2.0 credentials.',
                'is_active' => true,
                'metadata' => json_encode([
                    'provider' => 'ola_maps',
                    'category' => 'integrations',
                    'display_name' => 'Ola Maps API Key',
                    'placeholder' => 'Enter your Ola Maps API Key',
                    'optional' => true,
                    'note' => 'Use this if you prefer API Key authentication instead of OAuth 2.0',
                ]),
                'updated_by' => null,
                'created_at' => DB::raw('now()'),
                'updated_at' => DB::raw('now()'),
            ],
            [
                'id' => DB::raw('uuid_generate_v7()'),
                'business_id' => null,
                'setting_key' => 'ola_maps_auth_method',
                'setting_value' => 'oauth2',
                'encrypted' => null,
                'setting_type' => 'string',
                'description' => 'Select authentication method for Ola Maps: oauth2 or api_key',
                'is_active' => true,
                'metadata' => json_encode([
                    'provider' => 'ola_maps',
                    'category' => 'integrations',
                    'display_name' => 'Authentication Method',
                    'options' => ['oauth2', 'api_key'],
                ]),
                'updated_by' => null,
                'created_at' => DB::raw('now()'),
                'updated_at' => DB::raw('now()'),
            ],
            [
                'id' => DB::raw('uuid_generate_v7()'),
                'business_id' => null,
                'setting_key' => 'ola_maps_enabled',
                'setting_value' => 'false',
                'encrypted' => null,
                'setting_type' => 'boolean',
                'description' => 'Enable/disable Ola Maps integration for route optimization',
                'is_active' => true,
                'metadata' => json_encode([
                    'provider' => 'ola_maps',
                    'category' => 'integrations',
                    'display_name' => 'Enable Ola Maps',
                    'toggle' => true,
                ]),
                'updated_by' => null,
                'created_at' => DB::raw('now()'),
                'updated_at' => DB::raw('now()'),
            ],
            [
                'id' => DB::raw('uuid_generate_v7()'),
                'business_id' => null,
                'setting_key' => 'ola_maps_cache_minutes',
                'setting_value' => '60',
                'encrypted' => null,
                'setting_type' => 'number',
                'description' => 'Cache duration for Ola Maps API responses (in minutes)',
                'is_active' => true,
                'metadata' => json_encode([
                    'provider' => 'ola_maps',
                    'min' => 0,
                    'max' => 1440,
                    'default' => 60,
                    'category' => 'integrations',
                    'display_name' => 'Cache Duration (minutes)',
                    'hint' => 'Higher values reduce API calls but may show outdated routes',
                ]),
                'updated_by' => null,
                'created_at' => DB::raw('now()'),
                'updated_at' => DB::raw('now()'),
            ],
        ]);
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('system_settings');
    }
};
