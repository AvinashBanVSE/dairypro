<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     * 
     * PURPOSE: Add ALL foreign key constraints after all tables are created
     * NOTE: This migration runs LAST to ensure all tables exist before adding FKs
     * 
     * CRITICAL: This prevents foreign key constraint errors where a FK might
     * reference a table that hasn't been created yet
     */
    public function up(): void
    {
        // ============================================================
        // GROUP 1: MULTI-TENANCY FOREIGN KEYS
        // ============================================================
        
        Schema::table('branches', function (Blueprint $table) {
            $table->foreign('business_id')->references('id')->on('businesses')->onUpdate('NO ACTION')->onDelete('CASCADE');
        });
        
        // ============================================================
        // GROUP 2: USER MANAGEMENT FOREIGN KEYS
        // ============================================================
        
        Schema::table('users', function (Blueprint $table) {
            $table->foreign('branch_id')->references('id')->on('branches')->onUpdate('NO ACTION')->onDelete('NO ACTION');
            $table->foreign('business_id')->references('id')->on('businesses')->onUpdate('NO ACTION')->onDelete('CASCADE');
        });
        
        Schema::table('user_roles', function (Blueprint $table) {
            $table->foreign('user_id')->references('id')->on('users')->onUpdate('NO ACTION')->onDelete('CASCADE');
        });
        
        Schema::table('user_permissions', function (Blueprint $table) {
            $table->foreign('user_id')->references('id')->on('users')->onUpdate('NO ACTION')->onDelete('CASCADE');
            $table->foreign('granted_by')->references('id')->on('users')->onUpdate('NO ACTION')->onDelete('SET NULL');
        });
        
        // ============================================================
        // GROUP 3: CUSTOMER MANAGEMENT FOREIGN KEYS
        // ============================================================
        
        Schema::table('customers', function (Blueprint $table) {
            $table->foreign('branch_id')->references('id')->on('branches')->onUpdate('NO ACTION')->onDelete('NO ACTION');
            $table->foreign('business_id')->references('id')->on('businesses')->onUpdate('NO ACTION')->onDelete('CASCADE');
        });
        
        Schema::table('customer_history', function (Blueprint $table) {
            $table->foreign('customer_id')->references('id')->on('customers')->onUpdate('NO ACTION')->onDelete('CASCADE');
            $table->foreign('changed_by')->references('id')->on('users')->onUpdate('NO ACTION')->onDelete('SET NULL');
        });
        
        Schema::table('customer_ledger', function (Blueprint $table) {
            $table->foreign('branch_id')->references('id')->on('branches')->onUpdate('NO ACTION')->onDelete('CASCADE');
            $table->foreign('business_id')->references('id')->on('businesses')->onUpdate('NO ACTION')->onDelete('CASCADE');
            $table->foreign('customer_id')->references('id')->on('customers')->onUpdate('NO ACTION')->onDelete('CASCADE');
        });
        
        Schema::table('adjustment_notes', function (Blueprint $table) {
            $table->foreign('business_id')->references('id')->on('businesses')->onUpdate('NO ACTION')->onDelete('CASCADE');
            $table->foreign('branch_id')->references('id')->on('branches')->onUpdate('NO ACTION')->onDelete('NO ACTION');
            $table->foreign('customer_id')->references('id')->on('customers')->onUpdate('NO ACTION')->onDelete('CASCADE');
            $table->foreign('approved_by')->references('id')->on('users')->onUpdate('NO ACTION')->onDelete('NO ACTION');
        });
        
        // ============================================================
        // GROUP 4: PRODUCT MANAGEMENT FOREIGN KEYS
        // ============================================================
        
        Schema::table('brands', function (Blueprint $table) {
            $table->foreign('branch_id')->references('id')->on('branches')->onUpdate('NO ACTION')->onDelete('NO ACTION');
            $table->foreign('business_id')->references('id')->on('businesses')->onUpdate('NO ACTION')->onDelete('CASCADE');
        });
        
        Schema::table('categories', function (Blueprint $table) {
            $table->foreign('branch_id')->references('id')->on('branches')->onUpdate('NO ACTION')->onDelete('NO ACTION');
            $table->foreign('brand_id')->references('id')->on('brands')->onUpdate('NO ACTION')->onDelete('CASCADE');
            $table->foreign('business_id')->references('id')->on('businesses')->onUpdate('NO ACTION')->onDelete('CASCADE');
        });
        
        Schema::table('subcategories', function (Blueprint $table) {
            $table->foreign('branch_id')->references('id')->on('branches')->onUpdate('NO ACTION')->onDelete('NO ACTION');
            $table->foreign('category_id')->references('id')->on('categories')->onUpdate('NO ACTION')->onDelete('CASCADE');
            $table->foreign('business_id')->references('id')->on('businesses')->onUpdate('NO ACTION')->onDelete('CASCADE');
        });
        
        Schema::table('product_variants', function (Blueprint $table) {
            $table->foreign('branch_id')->references('id')->on('branches')->onUpdate('NO ACTION')->onDelete('NO ACTION');
            $table->foreign('subcategory_id')->references('id')->on('subcategories')->onUpdate('NO ACTION')->onDelete('CASCADE');
            $table->foreign('business_id')->references('id')->on('businesses')->onUpdate('NO ACTION')->onDelete('CASCADE');
        });
        
        Schema::table('product_prices', function (Blueprint $table) {
            $table->foreign('branch_id')->references('id')->on('branches')->onUpdate('NO ACTION')->onDelete('NO ACTION');
            $table->foreign('product_variant_id')->references('id')->on('product_variants')->onUpdate('NO ACTION')->onDelete('CASCADE');
            $table->foreign('created_by')->references('id')->on('users')->onUpdate('NO ACTION')->onDelete('NO ACTION');
            $table->foreign('closed_by')->references('id')->on('users')->onUpdate('NO ACTION')->onDelete('SET NULL');
            $table->foreign('business_id')->references('id')->on('businesses')->onUpdate('NO ACTION')->onDelete('CASCADE');
        });
        
        Schema::table('inventory', function (Blueprint $table) {
            $table->foreign('branch_id')->references('id')->on('branches')->onUpdate('NO ACTION')->onDelete('NO ACTION');
            $table->foreign('product_variant_id')->references('id')->on('product_variants')->onUpdate('NO ACTION')->onDelete('NO ACTION');
            $table->foreign('business_id')->references('id')->on('businesses')->onUpdate('NO ACTION')->onDelete('CASCADE');
        });
        
        // ============================================================
        // GROUP 5: SUBSCRIPTION & DELIVERY FOREIGN KEYS
        // ============================================================
        
        Schema::table('subscriptions', function (Blueprint $table) {
            $table->foreign('branch_id')->references('id')->on('branches')->onUpdate('NO ACTION')->onDelete('CASCADE');
            $table->foreign('customer_id')->references('id')->on('customers')->onUpdate('NO ACTION')->onDelete('CASCADE');
            $table->foreign('product_variant_id')->references('id')->on('product_variants')->onUpdate('NO ACTION')->onDelete('NO ACTION');
            $table->foreign('business_id')->references('id')->on('businesses')->onUpdate('NO ACTION')->onDelete('CASCADE');
        });
        
        Schema::table('deliveries', function (Blueprint $table) {
            $table->foreign('branch_id')->references('id')->on('branches')->onUpdate('NO ACTION')->onDelete('CASCADE');
            $table->foreign('subscription_id')->references('id')->on('subscriptions')->onUpdate('NO ACTION')->onDelete('NO ACTION');
            $table->foreign('customer_id')->references('id')->on('customers')->onUpdate('NO ACTION')->onDelete('NO ACTION');
            $table->foreign('product_variant_id')->references('id')->on('product_variants')->onUpdate('NO ACTION')->onDelete('NO ACTION');
            $table->foreign('assigned_to')->references('id')->on('users')->onUpdate('NO ACTION')->onDelete('NO ACTION');
            $table->foreign('business_id')->references('id')->on('businesses')->onUpdate('NO ACTION')->onDelete('CASCADE');
        });
        
        Schema::table('subscription_logs', function (Blueprint $table) {
            $table->foreign('subscription_id')->references('id')->on('subscriptions')->onUpdate('NO ACTION')->onDelete('CASCADE');
            $table->foreign('user_id')->references('id')->on('users')->onUpdate('NO ACTION')->onDelete('SET NULL');
        });
        
        // ============================================================
        // GROUP 6: POINT OF SALE FOREIGN KEYS
        // ============================================================
        
        Schema::table('counter_sales', function (Blueprint $table) {
            $table->foreign('branch_id')->references('id')->on('branches')->onUpdate('NO ACTION')->onDelete('NO ACTION');
            $table->foreign('business_id')->references('id')->on('businesses')->onUpdate('NO ACTION')->onDelete('CASCADE');
            $table->foreign('customer_id')->references('id')->on('customers')->onUpdate('NO ACTION')->onDelete('NO ACTION');
            $table->foreign('created_by')->references('id')->on('users')->onUpdate('NO ACTION')->onDelete('NO ACTION');
        });
        
        Schema::table('counter_sale_items', function (Blueprint $table) {
            $table->foreign('branch_id')->references('id')->on('branches')->onUpdate('NO ACTION')->onDelete('CASCADE');
            $table->foreign('business_id')->references('id')->on('businesses')->onUpdate('NO ACTION')->onDelete('CASCADE');
            $table->foreign('counter_sale_id')->references('id')->on('counter_sales')->onUpdate('NO ACTION')->onDelete('CASCADE');
            $table->foreign('product_variant_id')->references('id')->on('product_variants')->onUpdate('NO ACTION')->onDelete('NO ACTION');
        });
        
        // ============================================================
        // GROUP 7: BILLING & INVOICING FOREIGN KEYS
        // ============================================================
        
        Schema::table('invoices', function (Blueprint $table) {
            $table->foreign('branch_id')->references('id')->on('branches')->onUpdate('NO ACTION')->onDelete('CASCADE');
            $table->foreign('customer_id')->references('id')->on('customers')->onUpdate('NO ACTION')->onDelete('CASCADE');
            $table->foreign('business_id')->references('id')->on('businesses')->onUpdate('NO ACTION')->onDelete('CASCADE');
        });
        
        Schema::table('invoice_items', function (Blueprint $table) {
            $table->foreign('branch_id')->references('id')->on('branches')->onUpdate('NO ACTION')->onDelete('CASCADE');
            $table->foreign('business_id')->references('id')->on('businesses')->onUpdate('NO ACTION')->onDelete('CASCADE');
            $table->foreign('invoice_id')->references('id')->on('invoices')->onUpdate('NO ACTION')->onDelete('CASCADE');
        });
        
        Schema::table('payments', function (Blueprint $table) {
            $table->foreign('branch_id')->references('id')->on('branches')->onUpdate('NO ACTION')->onDelete('CASCADE');
            $table->foreign('customer_id')->references('id')->on('customers')->onUpdate('NO ACTION')->onDelete('CASCADE');
            $table->foreign('recorded_by')->references('id')->on('users')->onUpdate('NO ACTION')->onDelete('NO ACTION');
            $table->foreign('business_id')->references('id')->on('businesses')->onUpdate('NO ACTION')->onDelete('CASCADE');
        });
        
        // ============================================================
        // GROUP 8: SUPPLIER MANAGEMENT & INVENTORY FOREIGN KEYS
        // ============================================================
        
        Schema::table('suppliers', function (Blueprint $table) {
            $table->foreign('branch_id')->references('id')->on('branches')->onUpdate('NO ACTION')->onDelete('CASCADE');
            $table->foreign('business_id')->references('id')->on('businesses')->onUpdate('NO ACTION')->onDelete('CASCADE');
        });
        
        Schema::table('purchase_orders', function (Blueprint $table) {
            $table->foreign('branch_id')->references('id')->on('branches')->onUpdate('NO ACTION')->onDelete('CASCADE');
            $table->foreign('supplier_id')->references('id')->on('suppliers')->onUpdate('NO ACTION')->onDelete('CASCADE');
            $table->foreign('created_by')->references('id')->on('users')->onUpdate('NO ACTION')->onDelete('CASCADE');
            $table->foreign('approved_by')->references('id')->on('users')->onUpdate('NO ACTION')->onDelete('SET NULL');
            $table->foreign('business_id')->references('id')->on('businesses')->onUpdate('NO ACTION')->onDelete('CASCADE');
        });
        
        Schema::table('purchase_order_items', function (Blueprint $table) {
            $table->foreign('purchase_order_id')->references('id')->on('purchase_orders')->onUpdate('NO ACTION')->onDelete('CASCADE');
            $table->foreign('product_variant_id')->references('id')->on('product_variants')->onUpdate('NO ACTION')->onDelete('CASCADE');
        });
        
        Schema::table('goods_receipts', function (Blueprint $table) {
            $table->foreign('branch_id')->references('id')->on('branches')->onUpdate('NO ACTION')->onDelete('CASCADE');
            $table->foreign('purchase_order_id')->references('id')->on('purchase_orders')->onUpdate('NO ACTION')->onDelete('SET NULL');
            $table->foreign('supplier_id')->references('id')->on('suppliers')->onUpdate('NO ACTION')->onDelete('CASCADE');
            $table->foreign('received_by')->references('id')->on('users')->onUpdate('NO ACTION')->onDelete('CASCADE');
            $table->foreign('business_id')->references('id')->on('businesses')->onUpdate('NO ACTION')->onDelete('CASCADE');
        });
        
        Schema::table('goods_receipt_items', function (Blueprint $table) {
            $table->foreign('goods_receipt_id')->references('id')->on('goods_receipts')->onUpdate('NO ACTION')->onDelete('CASCADE');
            $table->foreign('product_variant_id')->references('id')->on('product_variants')->onUpdate('NO ACTION')->onDelete('CASCADE');
        });
        
        Schema::table('supplier_payments', function (Blueprint $table) {
            $table->foreign('branch_id')->references('id')->on('branches')->onUpdate('NO ACTION')->onDelete('CASCADE');
            $table->foreign('business_id')->references('id')->on('businesses')->onUpdate('NO ACTION')->onDelete('CASCADE');
            $table->foreign('supplier_id')->references('id')->on('suppliers')->onUpdate('NO ACTION')->onDelete('CASCADE');
            $table->foreign('recorded_by')->references('id')->on('users')->onUpdate('NO ACTION')->onDelete('CASCADE');
        });
        
        Schema::table('supplier_monthly_statements', function (Blueprint $table) {
            $table->foreign('branch_id')->references('id')->on('branches')->onUpdate('NO ACTION')->onDelete('CASCADE');
            $table->foreign('business_id')->references('id')->on('businesses')->onUpdate('NO ACTION')->onDelete('CASCADE');
            $table->foreign('supplier_id')->references('id')->on('suppliers')->onUpdate('NO ACTION')->onDelete('CASCADE');
            $table->foreign('created_by')->references('id')->on('users')->onUpdate('NO ACTION')->onDelete('CASCADE');
        });
        
        Schema::table('supplier_monthly_payments', function (Blueprint $table) {
            $table->foreign('branch_id')->references('id')->on('branches')->onUpdate('NO ACTION')->onDelete('CASCADE');
            $table->foreign('business_id')->references('id')->on('businesses')->onUpdate('NO ACTION')->onDelete('CASCADE');
            $table->foreign('supplier_id')->references('id')->on('suppliers')->onUpdate('NO ACTION')->onDelete('CASCADE');
            $table->foreign('statement_id')->references('id')->on('supplier_monthly_statements')->onUpdate('NO ACTION')->onDelete('CASCADE');
            $table->foreign('recorded_by')->references('id')->on('users')->onUpdate('NO ACTION')->onDelete('CASCADE');
        });
        
        Schema::table('supplier_ledger', function (Blueprint $table) {
            $table->foreign('branch_id')->references('id')->on('branches')->onUpdate('NO ACTION')->onDelete('CASCADE');
            $table->foreign('business_id')->references('id')->on('businesses')->onUpdate('NO ACTION')->onDelete('CASCADE');
            $table->foreign('supplier_id')->references('id')->on('suppliers')->onUpdate('NO ACTION')->onDelete('CASCADE');
            $table->foreign('created_by')->references('id')->on('users')->onUpdate('NO ACTION')->onDelete('CASCADE');
        });
        
        Schema::table('stock_movements', function (Blueprint $table) {
            $table->foreign('branch_id')->references('id')->on('branches')->onUpdate('NO ACTION')->onDelete('CASCADE');
            $table->foreign('inventory_id')->references('id')->on('inventory')->onUpdate('NO ACTION')->onDelete('CASCADE');
            $table->foreign('created_by')->references('id')->on('users')->onUpdate('NO ACTION')->onDelete('NO ACTION');
            $table->foreign('business_id')->references('id')->on('businesses')->onUpdate('NO ACTION')->onDelete('CASCADE');
        });
        
        // ============================================================
        // GROUP 9: PRODUCTION/PROCESSING FOREIGN KEYS
        // ============================================================
        
        Schema::table('raw_material_processings', function (Blueprint $table) {
            $table->foreign('branch_id')->references('id')->on('branches')->onUpdate('NO ACTION')->onDelete('CASCADE');
            $table->foreign('business_id')->references('id')->on('businesses')->onUpdate('NO ACTION')->onDelete('CASCADE');
            $table->foreign('goods_receipt_id')->references('id')->on('goods_receipts')->onUpdate('NO ACTION')->onDelete('CASCADE');
            $table->foreign('processed_by')->references('id')->on('users')->onUpdate('NO ACTION')->onDelete('CASCADE');
        });
        
        Schema::table('raw_material_processing_outputs', function (Blueprint $table) {
            $table->foreign('raw_material_processing_id')->references('id')->on('raw_material_processings')->onUpdate('NO ACTION')->onDelete('CASCADE');
            $table->foreign('product_variant_id')->references('id')->on('product_variants')->onUpdate('NO ACTION')->onDelete('CASCADE');
        });
        
        // ============================================================
        // GROUP 10: AUDIT & LOGGING FOREIGN KEYS
        // ============================================================
        
        Schema::table('audit_logs', function (Blueprint $table) {
            $table->foreign('user_id')->references('id')->on('users')->onUpdate('NO ACTION')->onDelete('NO ACTION');
        });
        
        Schema::table('system_logs', function (Blueprint $table) {
            $table->foreign('branch_id')->references('id')->on('branches')->onUpdate('NO ACTION')->onDelete('SET NULL');
            $table->foreign('user_id')->references('id')->on('users')->onUpdate('NO ACTION')->onDelete('SET NULL');
        });
        
        Schema::table('system_settings', function (Blueprint $table) {
            $table->foreign('updated_by')->references('id')->on('users')->onUpdate('NO ACTION')->onDelete('NO ACTION');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        // Simply skip rollback - this migration is for adding constraints only
        // Rollback is not critical as it would require complex constraint ordering
    }
};
