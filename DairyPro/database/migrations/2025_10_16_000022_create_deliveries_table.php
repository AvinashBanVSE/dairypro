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
     * TABLE: deliveries (24 columns)
     * PURPOSE: Individual delivery records
     * MULTI-TENANCY: Has business_id and branch_id
     * GPS: latitude/longitude with 10-second timeout
     */
    public function up(): void
    {
        Schema::create('deliveries', function (Blueprint $table) {
            // Primary key
            $table->uuid('id')->primary()->default(DB::raw('uuid_generate_v7()'));
            
            // Multi-tenancy
            $table->uuid('branch_id');
            
            // References
            $table->uuid('delivery_group_id')->nullable();
            $table->uuid('subscription_id')->nullable();
            $table->uuid('customer_id');
            $table->uuid('product_variant_id');
            
            // Delivery details
            $table->integer('package_quantity');
            $table->integer('delivered_package_count')->nullable();
            $table->decimal('unit_price', 10, 2);
            $table->decimal('total_amount', 10, 2);
            $table->date('delivery_date');
            $table->string('delivery_slot', 255);
            
            // Assignment
            $table->uuid('assigned_to')->nullable();
            $table->timestamp('assigned_at')->nullable();
            
            // Status
            $table->string('status', 255)->default('pending');
            $table->timestamp('completed_at')->nullable();
            
            // GPS tracking
            $table->decimal('gps_latitude', 10, 8)->nullable();
            $table->decimal('gps_longitude', 11, 8)->nullable();
            $table->boolean('gps_captured')->default(false);
            
            // Notes
            $table->text('delivery_note')->nullable();
            
            // Timestamps
            $table->timestamp('created_at')->default(DB::raw('now()'));
            $table->timestamp('updated_at')->default(DB::raw('now()'));
            
            // Discount
            $table->decimal('discount_amount', 10, 2)->default(0);
            
            // Multi-tenancy
            $table->uuid('business_id');
            
            // Indexes
            $table->index(['customer_id', 'delivery_date', 'delivery_slot']);
            $table->index('delivery_group_id');
            $table->index(['delivery_date', 'delivery_slot']);
            $table->index(['assigned_to', 'delivery_date']);
            $table->index('status');
            $table->index('customer_id');
            $table->index(['assigned_to', 'status', 'delivery_date']);
            $table->index(['customer_id', 'delivery_date']);
            $table->index(['subscription_id', 'status']);
            $table->index(['business_id', 'delivery_date', 'status']);
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('deliveries');
    }
};
