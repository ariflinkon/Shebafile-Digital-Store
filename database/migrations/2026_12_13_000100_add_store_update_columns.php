<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Product image ratio and per-product purchase-count switch, "set your password" flag for accounts made at checkout,
 * pay-per-export, custom icons and related categories on tools, and export-only unlocks.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('products', function (Blueprint $table) {
            $table->string('image_ratio', 10)->default('10:7')->after('gallery');
            $table->boolean('show_sales_count')->nullable()->after('image_ratio'); // null = store setting
        });

        Schema::table('users', function (Blueprint $table) {
            // Account made at checkout with a generated password: the customer should choose their own.
            $table->boolean('must_set_password')->default(false)->after('password');
        });

        Schema::table('tools', function (Blueprint $table) {
            $table->string('custom_icon')->nullable()->after('icon');
            $table->boolean('export_fee_enabled')->default(false)->after('unlock_hours');
            $table->decimal('export_price', 10, 2)->nullable()->after('export_fee_enabled');
            $table->json('export_formats')->nullable()->after('export_price');
            $table->unsignedInteger('export_hours')->default(24)->after('export_formats'); // 0 = for good
            $table->json('category_ids')->nullable()->after('export_hours'); // suggested to buyers of these categories
        });

        Schema::table('tool_unlocks', function (Blueprint $table) {
            $table->string('scope', 12)->default('full')->after('order_id'); // full | export
        });
    }

    public function down(): void
    {
        Schema::table('tool_unlocks', fn (Blueprint $table) => $table->dropColumn('scope'));
        Schema::table('tools', fn (Blueprint $table) => $table->dropColumn(['custom_icon', 'export_fee_enabled', 'export_price', 'export_formats', 'export_hours', 'category_ids']));
        Schema::table('users', fn (Blueprint $table) => $table->dropColumn('must_set_password'));
        Schema::table('products', fn (Blueprint $table) => $table->dropColumn(['image_ratio', 'show_sales_count']));
    }
};
