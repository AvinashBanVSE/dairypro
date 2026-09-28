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
     * GROUP: Subscription & Delivery
     * TABLE: subscriptions (26 columns)
     * PURPOSE: Customer subscription records
     * MULTI-TENANCY: Has business_id and branch_id
     * SOFT DELETE: Yes (deleted_at)
     */
    public function up(): void
    {
        Schema::create('subscriptions', function (Blueprint $table) {
            // Primary key
            $table->uuid('id')->primary()->default(DB::raw('uuid_generate_v7()'));
            
            // Multi-tenancy
            $table->uuid('branch_id');
            
            // References
            $table->uuid('customer_id');
            $table->uuid('product_variant_id');
            
            // Subscription details
            $table->integer('package_quantity');
            $table->string('billing_type', 255);
            $table->string('delivery_schedule_type', 255)->default('custom');
            $table->string('price_type', 255)->default('retail');
            $table->string('delivery_slot', 255);
            $table->json('delivery_days')->default('{}');
            $table->json('excluded_dates')->default('[]');
            
            // Dates
            $table->date('start_date');
            $table->date('end_date')->nullable();
            
            // Status
            $table->boolean('auto_renew')->default(true);
            $table->boolean('is_active')->default(true);
            $table->boolean('is_paused')->default(false);
            $table->date('pause_start_date')->nullable();
            $table->date('pause_end_date')->nullable();
            
            // Timestamps
            $table->timestamp('created_at')->default(DB::raw('now()'));
            $table->timestamp('updated_at')->default(DB::raw('now()'));
            $table->timestamp('deleted_at')->nullable();
            
            // Additional fields
            $table->string('delivery_base_type', 255)->nullable();
            $table->integer('interval_days')->nullable();
            $table->date('last_delivery_date')->nullable();
            $table->date('next_delivery_date')->nullable();
            
            // Multi-tenancy
            $table->uuid('business_id');
            
            // Unique constraint
            $table->unique(['customer_id', 'product_variant_id', 'delivery_slot', 'billing_type']);
            
            // Indexes
            $table->index('customer_id');
            $table->index(['is_active', 'is_paused']);
            $table->index(['start_date', 'end_date']);
            $table->index(['customer_id', 'is_active']);
            $table->index(['billing_type', 'is_active', 'is_paused']);
            $table->index(['start_date', 'is_active']);
            $table->index('price_type');
            $table->index('delivery_schedule_type');
            $table->index(['customer_id', 'product_variant_id', 'delivery_slot']);
            $table->index(['business_id', 'is_active']);
            $table->index('deleted_at');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('subscriptions');
    }
};
