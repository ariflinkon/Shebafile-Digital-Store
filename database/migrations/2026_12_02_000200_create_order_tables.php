<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Orders. Amounts are BDT. Customer details are copied onto the order
 * (snapshot), so the order stays correct even if the account changes.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('orders', function (Blueprint $table) {
            $table->id();
            $table->string('number', 32)->unique();
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            // pending | processing | completed | on_hold | cancelled | refunded | failed
            $table->string('status', 20)->default('pending')->index();
            $table->string('currency', 3)->default('BDT');
            $table->string('display_currency', 3)->nullable(); // what the customer saw (e.g. USD)
            $table->decimal('exchange_rate', 18, 6)->nullable();

            $table->decimal('subtotal', 12, 2)->default(0);
            $table->decimal('discount_total', 12, 2)->default(0);
            $table->decimal('fee_total', 12, 2)->default(0);
            $table->decimal('tax_total', 12, 2)->default(0);
            $table->decimal('total', 12, 2)->default(0);
            $table->decimal('refunded_total', 12, 2)->default(0);
            $table->json('coupon_codes')->nullable();

            $table->string('customer_name')->nullable();
            $table->string('customer_email')->nullable()->index();
            $table->string('customer_phone', 32)->nullable()->index();
            $table->json('billing')->nullable(); // address, city, country, company
            $table->text('customer_note')->nullable();
            $table->boolean('marketing_consent')->default(false);

            $table->string('payment_method', 40)->nullable()->index();
            $table->string('payment_method_title')->nullable();
            $table->string('transaction_id')->nullable()->index();

            $table->timestamp('paid_at')->nullable();
            $table->timestamp('completed_at')->nullable();
            $table->timestamp('cancelled_at')->nullable();

            // Attribution: utm_*, fbclid, gclid, ttclid, referrer, landing page, device
            $table->json('attribution')->nullable();
            $table->string('ip_address', 45)->nullable();
            $table->string('user_agent', 512)->nullable();
            $table->string('device_type', 20)->nullable();
            $table->string('locale', 5)->nullable();

            $table->string('created_via', 20)->default('checkout'); // checkout | admin | api | import
            $table->string('legacy_id', 40)->nullable()->unique();   // WooCommerce order id
            $table->json('meta')->nullable();
            $table->timestamps();
            $table->softDeletes();

            $table->index(['status', 'created_at']);
        });

        Schema::create('order_items', function (Blueprint $table) {
            $table->id();
            $table->foreignId('order_id')->constrained()->cascadeOnDelete();
            $table->foreignId('product_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('variant_id')->nullable()->constrained('product_variants')->nullOnDelete();
            $table->string('name');           // snapshot of the product name at purchase
            $table->string('sku', 64)->nullable();
            $table->unsignedInteger('quantity')->default(1);
            $table->decimal('unit_price', 12, 2)->default(0);
            $table->decimal('total', 12, 2)->default(0);
            $table->string('kind', 20)->default('product'); // product | order_bump | upsell
            $table->json('meta')->nullable();
            $table->timestamps();
        });

        Schema::create('order_notes', function (Blueprint $table) {
            $table->id();
            $table->foreignId('order_id')->constrained()->cascadeOnDelete();
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $table->text('note');
            $table->boolean('is_customer_visible')->default(false);
            $table->boolean('is_system')->default(false);
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('order_notes');
        Schema::dropIfExists('order_items');
        Schema::dropIfExists('orders');
    }
};
