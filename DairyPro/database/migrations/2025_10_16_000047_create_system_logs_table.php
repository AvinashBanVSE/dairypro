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
     * TABLE: system_logs (12 columns)
     * PURPOSE: System event logging
     * MULTI-TENANCY: System-wide (no business_id)
     */
    public function up(): void
    {
        Schema::create('system_logs', function (Blueprint $table) {
            // Primary key
            $table->uuid('id')->primary()->default(DB::raw('uuid_generate_v7()'));
            
            // Context
            $table->uuid('user_id')->nullable();
            $table->uuid('branch_id')->nullable();
            
            // Log details
            $table->string('action', 100);
            $table->string('entity_type', 100)->nullable();
            $table->uuid('entity_id')->nullable();
            $table->json('changes')->nullable();
            
            // Request tracking
            $table->string('ip_address', 45)->nullable();
            $table->text('user_agent')->nullable();
            
            // Severity and message
            $table->string('severity', 255)->default('info');
            $table->text('message')->nullable();
            
            // Timestamp
            $table->timestamp('created_at')->default(DB::raw('now()'));
            
            // Indexes
            $table->index('user_id');
            $table->index('branch_id');
            $table->index('severity');
            $table->index('created_at');
            $table->index(['severity', 'created_at']);
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('system_logs');
    }
};
