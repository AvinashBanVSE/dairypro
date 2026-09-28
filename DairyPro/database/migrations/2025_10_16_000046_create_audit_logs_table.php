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
     * TABLE: audit_logs (10 columns)
     * PURPOSE: System-wide audit trail
     * MULTI-TENANCY: System-wide (no business_id)
     */
    public function up(): void
    {
        Schema::create('audit_logs', function (Blueprint $table) {
            // Primary key
            $table->uuid('id')->primary()->default(DB::raw('uuid_generate_v7()'));
            
            // User reference
            $table->uuid('user_id')->nullable();
            
            // Action details
            $table->string('action', 100);
            $table->string('entity_type', 50);
            $table->uuid('entity_id')->nullable();
            
            // Change tracking
            $table->json('old_values')->nullable();
            $table->json('new_values')->nullable();
            
            // Request tracking
            $table->string('ip_address', 45)->nullable();
            $table->text('user_agent')->nullable();
            
            // Timestamp
            $table->timestamp('created_at')->default(DB::raw('now()'));
            
            // Indexes
            $table->index('user_id');
            $table->index(['entity_type', 'entity_id']);
            $table->index('created_at');
            $table->index(['action', 'created_at']);
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('audit_logs');
    }
};
