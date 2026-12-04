<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Delivery after payment: download rights (entitlements) with limits and expiry,
 * a download log, and license keys for software with their activations.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('products', function (Blueprint $table) {
            $table->boolean('has_license')->default(false)->after('external_delivery');
            $table->unsignedInteger('license_activation_limit')->nullable()->after('has_license'); // null = unlimited
            $table->unsignedInteger('license_validity_days')->nullable()->after('license_activation_limit'); // null = lifetime
        });

        // One row per purchased product (a bundle gives one row per product inside it).
        Schema::create('entitlements', function (Blueprint $table) {
            $table->id();
            $table->foreignId('order_id')->constrained()->cascadeOnDelete();
            $table->foreignId('order_item_id')->nullable()->constrained()->cascadeOnDelete();
            $table->foreignId('product_id')->constrained()->cascadeOnDelete();
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $table->string('email')->nullable()->index();
            $table->integer('download_limit')->nullable();       // null = unlimited
            $table->unsignedInteger('downloads_used')->default(0);
            $table->timestamp('expires_at')->nullable();          // null = lifetime
            $table->timestamp('revoked_at')->nullable();
            $table->string('revoke_reason', 40)->nullable();      // refunded | cancelled | admin …
            $table->timestamp('last_downloaded_at')->nullable();
            $table->string('source', 10)->default('order');      // order | import | admin
            $table->timestamps();

            $table->unique(['order_item_id', 'product_id']);
            $table->index(['user_id', 'revoked_at']);
        });

        Schema::create('download_logs', function (Blueprint $table) {
            $table->id();
            $table->foreignId('entitlement_id')->constrained()->cascadeOnDelete();
            $table->foreignId('product_file_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $table->string('ip_address', 45)->nullable();
            $table->string('user_agent', 255)->nullable();
            $table->timestamp('created_at')->nullable()->index();
        });

        Schema::create('licenses', function (Blueprint $table) {
            $table->id();
            $table->string('key', 64)->unique();
            $table->foreignId('product_id')->constrained()->cascadeOnDelete();
            $table->foreignId('order_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('order_item_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('entitlement_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $table->string('email')->nullable()->index();
            $table->string('status', 10)->default('active')->index(); // active | revoked
            $table->string('revoke_reason', 40)->nullable();
            $table->unsignedInteger('activation_limit')->nullable(); // null = unlimited
            $table->timestamp('expires_at')->nullable();
            $table->text('notes')->nullable();
            $table->timestamps();
        });

        Schema::create('license_activations', function (Blueprint $table) {
            $table->id();
            $table->foreignId('license_id')->constrained()->cascadeOnDelete();
            $table->string('instance', 190); // domain, device id …
            $table->string('ip_address', 45)->nullable();
            $table->timestamp('last_checked_at')->nullable();
            $table->timestamps();
            $table->unique(['license_id', 'instance']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('license_activations');
        Schema::dropIfExists('licenses');
        Schema::dropIfExists('download_logs');
        Schema::dropIfExists('entitlements');
        Schema::table('products', function (Blueprint $table) {
            $table->dropColumn(['has_license', 'license_activation_limit', 'license_validity_days']);
        });
    }
};
