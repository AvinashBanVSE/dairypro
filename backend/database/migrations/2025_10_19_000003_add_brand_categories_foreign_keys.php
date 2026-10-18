<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     *
     * PURPOSE: Add foreign key constraints to brand_categories junction table
     * NOTE: This runs after the data migration to ensure referential integrity
     */
    public function up(): void
    {
        Schema::table('brand_categories', function (Blueprint $table) {
            $table->foreign('brand_id')->references('id')->on('brands')
                ->onUpdate('NO ACTION')->onDelete('CASCADE');
            $table->foreign('category_id')->references('id')->on('categories')
                ->onUpdate('NO ACTION')->onDelete('CASCADE');
            $table->foreign('branch_id')->references('id')->on('branches')
                ->onUpdate('NO ACTION')->onDelete('NO ACTION');
            $table->foreign('business_id')->references('id')->on('businesses')
                ->onUpdate('NO ACTION')->onDelete('CASCADE');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('brand_categories', function (Blueprint $table) {
            $table->dropForeign(['brand_id']);
            $table->dropForeign(['category_id']);
            $table->dropForeign(['branch_id']);
            $table->dropForeign(['business_id']);
        });
    }
};
