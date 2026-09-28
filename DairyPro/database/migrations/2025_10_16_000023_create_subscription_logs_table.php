<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     * 
     * GROUP: Subscription & Delivery
     * TABLE: subscription_logs (12 columns)
     * PURPOSE: Audit trail for subscription changes
     * MULTI-TENANCY: Audit table (no business_id needed)
     */
    public function up(): void
    {
        Schema::create('subscription_logs', function (Blueprint $table) {
            // Primary key
            $table->uuid('id')->primary();
            
            // References
            $table->uuid('subscription_id');
            
            // Log details
            $table->string('action', 255);
            $table->json('old_values')->nullable();
            $table->json('new_values')->nullable();
            $table->json('changes')->nullable();
            $table->string('reason', 255)->nullable();
            
            // User tracking
            $table->uuid('user_id')->nullable();
            $table->string('ip_address', 255)->nullable();
            $table->text('notes')->nullable();
            
            // Timestamps
            $table->timestamp('created_at')->nullable();
            $table->timestamp('updated_at')->nullable();
            
            // Indexes
            $table->index('subscription_id');
            $table->index('user_id');
            $table->index('created_at');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('subscription_logs');
    }
};
