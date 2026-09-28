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
     * GROUP: Multi-Tenancy
     * TABLE: businesses (18 columns)
     * PURPOSE: Top-level multi-tenant business entities
     * SOFT DELETE: Yes (deleted_at)
     */
    public function up(): void
    {
        Schema::create('businesses', function (Blueprint $table) {
            // Primary key
            $table->uuid('id')->primary()->default(DB::raw('uuid_generate_v7()'));
            
            // Business information
            $table->string('business_name', 255);
            $table->string('business_code', 50);
            $table->string('contact_person', 255)->nullable();
            $table->string('email', 255)->nullable();
            $table->string('phone', 20)->nullable();
            $table->text('address')->nullable();
            
            // Business type and subscription
            $table->string('business_type', 255)->default('dairy');
            $table->string('subscription_plan', 255)->default('basic');
            $table->string('subscription_status', 255)->default('trial');
            
            // Subscription dates
            $table->timestamp('trial_ends_at')->nullable();
            $table->timestamp('subscription_starts_at')->nullable();
            $table->timestamp('subscription_ends_at')->nullable();
            
            // Status and settings
            $table->boolean('is_active')->default(true);
            $table->json('settings')->default('{}');
            
            // Timestamps
            $table->timestamp('created_at')->default(DB::raw('now()'));
            $table->timestamp('updated_at')->default(DB::raw('now()'));
            $table->timestamp('deleted_at')->nullable();
            
            // Unique constraint
            $table->unique(['business_code', 'deleted_at']);
            
            // Indexes
            $table->index('deleted_at');
            $table->index(['is_active', 'subscription_status']);
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('businesses');
    }
};
