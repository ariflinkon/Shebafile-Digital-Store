<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Checkout: coupons, payment attempts (one per gateway redirect) and their raw events. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('orders', function (Blueprint $table) {
            $table->string('order_key', 40)->nullable()->unique()->after('number'); // guest access to pay / thank-you pages
            $table->string('checkout_token', 64)->nullable()->unique()->after('order_key'); // double-submit protection
        });

        Schema::create('coupons', function (Blueprint $table) {
            $table->id();
            $table->string('code', 40)->unique();
            $table->string('description')->nullable();
            $table->string('type', 10)->default('percent'); // percent | fixed
            $table->decimal('amount', 12, 2);
            $table->decimal('min_subtotal', 12, 2)->nullable();
            $table->decimal('max_discount', 12, 2)->nullable(); // cap for percent coupons
            $table->timestamp('starts_at')->nullable();
            $table->timestamp('ends_at')->nullable();
            $table->unsignedInteger('usage_limit')->nullable();
            $table->unsignedInteger('usage_limit_per_customer')->nullable();
            $table->unsignedInteger('used_count')->default(0);
            $table->json('product_ids')->nullable();   // only these products (empty = all)
            $table->json('category_ids')->nullable();  // only products in these categories
            $table->boolean('exclude_sale_items')->default(false);
            $table->boolean('first_order_only')->default(false);
            $table->boolean('is_active')->default(true);
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->softDeletes();
        });

        Schema::create('coupon_usages', function (Blueprint $table) {
            $table->id();
            $table->foreignId('coupon_id')->constrained()->cascadeOnDelete();
            $table->foreignId('order_id')->constrained()->cascadeOnDelete();
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $table->string('email')->nullable()->index();
            $table->decimal('discount', 12, 2)->default(0);
            $table->timestamps();
            $table->unique(['coupon_id', 'order_id']);
        });

        Schema::create('payments', function (Blueprint $table) {
            $table->id();
            $table->foreignId('order_id')->constrained()->cascadeOnDelete();
            $table->string('gateway', 20);                         // eps | test
            $table->string('mode', 10)->default('live');           // sandbox | live
            $table->string('merchant_transaction_id', 40)->unique(); // our id sent to the gateway
            $table->string('gateway_transaction_id')->nullable()->index();
            $table->decimal('amount', 12, 2);
            $table->string('currency', 3)->default('BDT');
            // initiated | pending | success | failed | cancelled | error
            $table->string('status', 12)->default('initiated')->index();
            $table->string('method')->nullable();                  // bKash, Nagad, card … as reported by the gateway
            $table->decimal('paid_amount', 12, 2)->nullable();
            $table->string('redirect_url', 2048)->nullable();
            $table->string('error')->nullable();
            $table->json('verification')->nullable();              // last verify response
            $table->timestamp('verified_at')->nullable();
            $table->string('ip_address', 45)->nullable();
            $table->timestamps();
        });

        // Every request/response/callback for audits and support ("I paid but…").
        Schema::create('payment_events', function (Blueprint $table) {
            $table->id();
            $table->foreignId('payment_id')->nullable()->constrained()->cascadeOnDelete();
            $table->string('gateway', 20);
            $table->string('type', 20); // initiate | callback | ipn | verify | error
            $table->json('payload')->nullable();
            $table->string('ip_address', 45)->nullable();
            $table->timestamp('created_at')->nullable();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('payment_events');
        Schema::dropIfExists('payments');
        Schema::dropIfExists('coupon_usages');
        Schema::dropIfExists('coupons');
        Schema::table('orders', function (Blueprint $table) {
            $table->dropUnique(['order_key']);
            $table->dropUnique(['checkout_token']);
            $table->dropColumn(['order_key', 'checkout_token']);
        });
    }
};
